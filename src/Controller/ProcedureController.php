<?php

namespace App\Controller;

use App\Entity\ProcedureDocument;
use App\Repository\ProcedureDocumentRepository;
use App\Service\ProcedureStockage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Procédures d'utilisation (utilisateur, moniteur, administrateur) : lecture à l'écran du
 * fichier Word (affiché par docx-preview), téléchargement, et dépôt des nouvelles versions par l'administrateur.
 */
final class ProcedureController extends AbstractController
{
    private const NIVEAU = 'utilisateur|moniteur|administrateur';

    public function __construct(private ProcedureDocumentRepository $documents, private ProcedureStockage $stockage)
    {
    }

    #[Route('/procedures', name: 'app_procedure_index', methods: ['GET'])]
    public function index(): Response
    {
        $visibles = array_filter(ProcedureDocument::NIVEAUX, fn (array $n) => $n['role'] === null || $this->isGranted($n['role']));

        return $this->render('procedure/index.html.twig', ['procedures' => $this->procedures($visibles)]);
    }

    #[Route('/procedures/{niveau}', name: 'app_procedure_lire', requirements: ['niveau' => self::NIVEAU], methods: ['GET'])]
    public function lire(string $niveau): Response
    {
        return $this->render('procedure/lire.html.twig', [
            'niveau' => $niveau,
            'procedure' => ProcedureDocument::NIVEAUX[$niveau],
            'document' => $this->enCours($niveau),
        ]);
    }

    #[Route('/procedures/{niveau}/word', name: 'app_procedure_word', requirements: ['niveau' => self::NIVEAU], methods: ['GET'])]
    public function word(string $niveau): Response
    {
        return $this->envoyer($this->enCours($niveau));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/procedures', name: 'app_procedure_admin', methods: ['GET'])]
    public function admin(): Response
    {
        return $this->render('procedure/admin.html.twig', [
            'procedures' => $this->procedures(ProcedureDocument::NIVEAUX),
            'tailleMax' => floor(UploadedFile::getMaxFilesize() / 1048576),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/procedures/{niveau}/deposer', name: 'app_procedure_deposer', requirements: ['niveau' => self::NIVEAU], methods: ['POST'])]
    public function deposer(string $niveau, Request $request, EntityManagerInterface $em): Response
    {
        $retour = $this->redirectToRoute('app_procedure_admin', ['_fragment' => $niveau], Response::HTTP_SEE_OTHER);

        // Au-delà de post_max_size, PHP vide toute la requête : le jeton aussi est perdu.
        if ($request->request->count() === 0 && $request->files->count() === 0) {
            $this->addFlash('danger', 'Rien n\'a été enregistré : le fichier est trop lourd.');

            return $retour;
        }
        if (!$this->isCsrfTokenValid('procedure_deposer' . $niveau, $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La page a expiré, recommence le dépôt.');

            return $retour;
        }

        $fichier = $request->files->get('word');
        if (!$fichier instanceof UploadedFile) {
            $this->addFlash('warning', 'Choisis d\'abord un fichier Word.');

            return $retour;
        }
        if ($erreur = $this->stockage->erreur($fichier)) {
            $this->addFlash('danger', $erreur);

            return $retour;
        }

        $em->persist($this->stockage->enregistrer($fichier, $niveau, $this->getUser()?->getUserIdentifier(), new \DateTime()));
        $em->flush();
        $this->addFlash('success', ProcedureDocument::NIVEAUX[$niveau]['titre'] . ' mise à jour.');

        return $retour;
    }

    /** Ressortir une version de l'historique. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/procedures/fichier/{id}', name: 'app_procedure_version', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function version(ProcedureDocument $document): Response
    {
        return $this->envoyer($document);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/procedures/fichier/{id}/supprimer', name: 'app_procedure_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(ProcedureDocument $document, Request $request, EntityManagerInterface $em): Response
    {
        $niveau = $document->getNiveau();
        if ($this->isCsrfTokenValid('procedure_supprimer' . $document->getId(), $request->request->getString('_token'))) {
            $em->remove($document);
            $em->flush();
            $this->stockage->supprimer($document);
            $this->addFlash('success', 'Fichier supprimé.');
        }

        return $this->redirectToRoute('app_procedure_admin', ['_fragment' => $niveau], Response::HTTP_SEE_OTHER);
    }

    private function procedures(array $niveaux): array
    {
        foreach ($niveaux as $cle => $infos) {
            $historique = $this->documents->historique($cle);
            $niveaux[$cle] = $infos + ['enCours' => $historique[0] ?? null, 'historique' => $historique];
        }

        return $niveaux;
    }

    /** La version en cours, après vérification du rôle. */
    private function enCours(string $niveau): ProcedureDocument
    {
        $role = ProcedureDocument::NIVEAUX[$niveau]['role'];
        if ($role !== null) {
            $this->denyAccessUnlessGranted($role);
        }

        return $this->documents->enCours($niveau) ?? throw $this->createNotFoundException('Cette procédure n\'a pas encore été déposée.');
    }

    private function envoyer(ProcedureDocument $document): BinaryFileResponse
    {
        if (!$this->stockage->existe($document)) {
            throw $this->createNotFoundException('Le fichier de cette procédure est introuvable sur l\'ordinateur.');
        }
        $nom = sprintf('%s EasyCleanESAT %s.docx', ProcedureDocument::NIVEAUX[$document->getNiveau()]['titre'], $document->getDateDepot()->format('d-m-Y'));
        $reponse = new BinaryFileResponse($this->stockage->chemin($document), public: false);
        $reponse->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom, str_replace('é', 'e', $nom));

        return $reponse;
    }
}
