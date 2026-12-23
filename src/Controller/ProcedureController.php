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
 * Procédures d'utilisation (utilisateur, moniteur, administrateur) : lecture en PDF,
 * téléchargement en Word, et dépôt des nouvelles versions par l'administrateur.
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

    /** Lire (PDF affiché par le navigateur) ou télécharger (Word) la version en cours. */
    #[Route('/procedures/{niveau}/{format}', name: 'app_procedure_fichier', requirements: ['niveau' => self::NIVEAU, 'format' => 'pdf|word'], methods: ['GET'])]
    public function fichier(string $niveau, string $format): Response
    {
        $role = ProcedureDocument::NIVEAUX[$niveau]['role'];
        if ($role !== null) {
            $this->denyAccessUnlessGranted($role);
        }
        $document = $this->documents->enCours($niveau, $format);
        if (!$document) {
            throw $this->createNotFoundException('Cette procédure n\'a pas encore été déposée.');
        }

        return $this->envoyer($document, $format === ProcedureDocument::WORD);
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

        $fichiers = array_filter([
            ProcedureDocument::WORD => $request->files->get('word'),
            ProcedureDocument::PDF => $request->files->get('pdf'),
        ]);
        if (!$fichiers) {
            $this->addFlash('warning', 'Choisis au moins un fichier, Word ou PDF.');

            return $retour;
        }
        // Tout ou rien : si un des deux fichiers est mauvais, on ne remplace aucune version.
        $erreurs = array_filter(array_map(fn (string $format) => $this->stockage->erreur($fichiers[$format], $format), array_keys($fichiers)));
        if ($erreurs) {
            foreach ($erreurs as $erreur) {
                $this->addFlash('danger', $erreur);
            }

            return $retour;
        }

        $date = new \DateTime();
        foreach ($fichiers as $format => $fichier) {
            $em->persist($this->stockage->enregistrer($fichier, $niveau, $format, $this->getUser()?->getUserIdentifier(), $date));
        }
        $em->flush();
        $this->addFlash('success', ProcedureDocument::NIVEAUX[$niveau]['titre'] . ' mise à jour.');

        return $retour;
    }

    /** Ressortir une version de l'historique. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/procedures/fichier/{id}', name: 'app_procedure_version', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function version(ProcedureDocument $document): Response
    {
        return $this->envoyer($document, true);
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
        $procedures = [];
        foreach ($niveaux as $cle => $infos) {
            $pdf = $this->documents->enCours($cle, ProcedureDocument::PDF);
            $word = $this->documents->enCours($cle, ProcedureDocument::WORD);
            $procedures[$cle] = $infos + [
                'pdf' => $pdf,
                'word' => $word,
                // Word déposé seul après le PDF : ce qu'on lit à l'écran n'est plus à jour.
                'pdfAncien' => $pdf && $word && $word->getDateDepot() > $pdf->getDateDepot(),
                'historique' => $this->documents->historique($cle),
            ];
        }

        return $procedures;
    }

    private function envoyer(ProcedureDocument $document, bool $telecharger): BinaryFileResponse
    {
        if (!$this->stockage->existe($document)) {
            throw $this->createNotFoundException('Le fichier de cette procédure est introuvable sur l\'ordinateur.');
        }
        $extension = pathinfo($document->getFichier(), PATHINFO_EXTENSION);
        $nom = sprintf('%s EasyCleanESAT %s.%s', ProcedureDocument::NIVEAUX[$document->getNiveau()]['titre'], $document->getDateDepot()->format('d-m-Y'), $extension);
        $reponse = new BinaryFileResponse($this->stockage->chemin($document), public: false);
        $reponse->headers->set('Content-Type', match ($extension) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            default => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        });
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->setContentDisposition(
            $telecharger ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $nom,
            str_replace('é', 'e', $nom),
        );

        return $reponse;
    }
}
