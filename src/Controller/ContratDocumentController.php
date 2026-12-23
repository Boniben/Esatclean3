<?php

namespace App\Controller;

use App\Entity\Contrat;
use App\Entity\ContratDocument;
use App\Repository\ClientRepository;
use App\Service\ContratStockage;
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
 * Documents d'un contrat : le contrat signé (PDF) s'ouvre pour tout le monde, le contrat
 * non signé (Word) et l'historique sont réservés à l'administrateur, qui dépose les fichiers.
 */
final class ContratDocumentController extends AbstractController
{
    use RetourListeTrait;

    private const TYPE = ContratDocument::SIGNE . '|' . ContratDocument::WORD;

    private const MIMES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'doc' => 'application/msword',
    ];

    public function __construct(private ContratStockage $stockage)
    {
    }

    #[Route('/contrat/{id}/contrat-signe', name: 'app_contrat_document_signe', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function signe(Contrat $contrat): Response
    {
        return $this->envoyer($contrat->getDocument(ContratDocument::SIGNE));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/contrat/{id}/contrat-word', name: 'app_contrat_document_word', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function word(Contrat $contrat): Response
    {
        return $this->envoyer($contrat->getDocument(ContratDocument::WORD));
    }

    /** Tous les contrats sur une page, pour déposer ou remplacer leurs documents. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/contrats/documents', name: 'app_contrat_document_admin', methods: ['GET'])]
    public function admin(ClientRepository $clients): Response
    {
        return $this->render('contrat/documents.html.twig', ['clients' => $clients->findBy([], ['nom' => 'ASC'])]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/contrats/{id}/documents/{type}/deposer', name: 'app_contrat_document_deposer', requirements: ['id' => '\d+', 'type' => self::TYPE], methods: ['POST'])]
    public function deposer(Contrat $contrat, string $type, Request $request, EntityManagerInterface $em): Response
    {
        // « retour » est dans l'adresse : il survit à un envoi trop lourd, que PHP vide entièrement.
        $retour = $this->retour($request, $contrat);

        if ($request->request->count() === 0 && $request->files->count() === 0) {
            $this->addFlash('danger', sprintf('Rien n\'a été enregistré : le fichier est trop lourd (maximum %d Mo).', floor(UploadedFile::getMaxFilesize() / 1048576)));

            return $retour;
        }
        if (!$this->isCsrfTokenValid('contrat_document' . $contrat->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La page a expiré, recommence le dépôt.');

            return $retour;
        }

        $fichier = $request->files->get('fichier');
        if (!$fichier instanceof UploadedFile) {
            $this->addFlash('warning', 'Choisis d\'abord un fichier.');

            return $retour;
        }
        if ($erreur = $this->stockage->erreur($fichier, $type)) {
            $this->addFlash('danger', $erreur);

            return $retour;
        }

        $em->persist($this->stockage->enregistrer($fichier, $contrat, $type, $this->getUser()?->getUserIdentifier(), new \DateTime()));
        $em->flush();
        $infos = ContratDocument::TYPES[$type];
        $this->addFlash('success', sprintf('%s (%s) enregistré pour le contrat « %s ».', $infos['titre'], $infos['format'], $contrat->getNumero()));

        return $retour;
    }

    /** Ressortir une version de l'historique. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/contrats/documents/{id}', name: 'app_contrat_document_version', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function version(ContratDocument $document): Response
    {
        return $this->envoyer($document);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/contrats/documents/{id}/supprimer', name: 'app_contrat_document_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(ContratDocument $document, Request $request, EntityManagerInterface $em): Response
    {
        $contrat = $document->getContrat();
        if ($this->isCsrfTokenValid('contrat_document' . $contrat->getId(), $request->request->getString('_token'))) {
            $versions = $contrat->getHistoriqueDocuments($document->getType());
            if ($versions[0] === $document && isset($versions[1])) {
                $versions[1]->setDateRemplacement(null); // elle redevient la version en cours
            }
            $em->remove($document); // le fichier part avec (ContratDocumentSupprimeListener)
            $em->flush();
            $this->addFlash('success', 'Fichier supprimé.');
        }

        return $this->retour($request, $contrat);
    }

    private function retour(Request $request, Contrat $contrat): Response
    {
        $retour = self::retourValide($request->query->getString('retour'));

        return $retour ? $this->redirect($retour, Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_contrat_show', ['id' => $contrat->getId(), '_fragment' => 'documents'], Response::HTTP_SEE_OTHER);
    }

    /** Le PDF s'affiche dans le navigateur, le Word se télécharge. */
    private function envoyer(?ContratDocument $document): BinaryFileResponse
    {
        if (!$document) {
            throw $this->createNotFoundException('Ce document n\'a pas encore été déposé.');
        }
        if (!$this->stockage->existe($document)) {
            throw $this->createNotFoundException('Le fichier de ce contrat est introuvable sur l\'ordinateur.');
        }

        $contrat = $document->getContrat();
        $extension = $document->getExtension();
        $nom = sprintf('%s %s %s.%s', ContratDocument::TYPES[$document->getType()]['titre'], $contrat->getNumero(), $contrat->getSitesClient()->getClient()->getNom(), $extension);
        $nom = str_replace(['/', '\\', '%'], '-', $nom);

        $reponse = new BinaryFileResponse($this->stockage->chemin($document), public: false);
        $reponse->headers->set('Content-Type', self::MIMES[$extension]);
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->setContentDisposition(
            $extension === 'pdf' ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nom,
            sprintf('contrat-%d.%s', $contrat->getId(), $extension),
        );

        return $reponse;
    }
}
