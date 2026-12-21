<?php

namespace App\Controller;

use App\Entity\Magnet;
use App\Repository\MagnetAImprimerRepository;
use App\Repository\TypeNecessaireRepository;
use App\Service\MagnetDonnees;
use App\Service\MagnetLot;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Réimprimer des magnets » : choix d'une famille, liste nom / code avec cases à cocher,
 * impression en lot, et onglet « Nouveaux magnets à imprimer ».
 */
#[IsGranted('ROLE_MONITEUR')]
class MagnetLotController extends AbstractController
{
    #[Route('/magnet/reimprimer', name: 'app_magnet_reimprimer', methods: ['GET'])]
    public function index(Request $request, MagnetLot $lot): Response
    {
        $onglet = $request->query->get('onglet') === 'nouveaux' ? 'nouveaux' : 'toutes';

        return $this->render('magnet_lot/index.html.twig', [
            'onglet' => $onglet,
            'familles' => $onglet === 'toutes' ? $lot->familles() : [],
            'lignes' => $onglet === 'nouveaux' ? $lot->nouveaux() : [],
            'nb_nouveaux' => count($lot->nouveaux()),
        ]);
    }

    #[Route('/magnet/reimprimer/{famille}', name: 'app_magnet_reimprimer_liste', methods: ['GET'], requirements: ['famille' => 'produit|meo_produit|necessaire|client|temperature'])]
    public function liste(string $famille, Request $request, MagnetLot $lot, TypeNecessaireRepository $types): Response
    {
        $typeId = $request->query->getInt('type');
        $type = $famille === Magnet::CIBLE_NECESSAIRE && $typeId ? $types->find($typeId) : null;
        $titre = MagnetLot::FAMILLES[$famille][0].($famille === Magnet::CIBLE_NECESSAIRE ? ' : '.($type?->getNom() ?? 'sans type') : '');

        return $this->render('magnet_lot/index.html.twig', [
            'onglet' => 'toutes',
            'famille' => $famille,
            'icone' => MagnetLot::FAMILLES[$famille][1],
            'titre' => $titre,
            'lignes' => $lot->lignes($famille, $type?->getId()),
            'nb_nouveaux' => count($lot->nouveaux()),
        ]);
    }

    /** Impression en lot : ?e[]=produit:12&e[]=necessaire:4 (&marquer=1 depuis l'onglet « Nouveaux »). */
    #[Route('/magnet/lot', name: 'app_magnet_lot', methods: ['GET'])]
    public function imprimerLot(Request $request, MagnetLot $lot, MagnetDonnees $donnees): Response
    {
        $groupes = [];
        $cles = [];
        foreach (array_unique(array_map('strval', $request->query->all('e'))) as $cle) {
            $element = $lot->element($cle);
            if (!$element) {
                continue;
            }
            $rendus = array_map(fn (Magnet $m) => $donnees->rendu($m, $element), $lot->modelesPour($element));
            if ($rendus) {
                $groupes[] = ['titre' => $lot->titre($element), 'rendus' => $rendus];
                $cles[] = $cle;
            }
        }
        if (!$groupes) {
            $this->addFlash('warning', 'Coche au moins une ligne qui a un magnet.');

            return $this->redirect($this->retourSur($request));
        }

        return $this->render('magnet/imprimer.html.twig', [
            'titre' => count($groupes).' élément'.(count($groupes) > 1 ? 's' : ''),
            'retour' => $this->retourSur($request),
            'groupes' => $groupes,
            'nb_rendus' => array_sum(array_map(fn ($g) => count($g['rendus']), $groupes)),
            'marquer' => $request->query->getBoolean('marquer') ? $cles : [],
        ]);
    }

    /** Retire des lignes de « Nouveaux magnets à imprimer » (imprimées, ou à ignorer). */
    #[Route('/magnet/nouveaux/retirer', name: 'app_magnet_nouveaux_retirer', methods: ['POST'])]
    public function retirer(Request $request, MagnetAImprimerRepository $repository): Response
    {
        if (!$this->isCsrfTokenValid('magnets_nouveaux', $request->request->getString('_token'))) {
            throw new NotFoundHttpException();
        }
        $n = $repository->retirerCles($request->request->all('e'));
        $this->addFlash('success', $n > 1 ? $n.' lignes retirées des nouveaux magnets.' : ($n ? '1 ligne retirée des nouveaux magnets.' : 'Aucune ligne retirée.'));

        return $this->redirectToRoute('app_magnet_reimprimer', ['onglet' => 'nouveaux'], Response::HTTP_SEE_OTHER);
    }

    /** Lien « ← Retour » : la liste d'où l'on vient (seulement une page de cette application). */
    private function retourSur(Request $request): string
    {
        $retour = (string) $request->query->get('retour');

        return str_starts_with($retour, '/') && !str_starts_with($retour, '//') ? $retour : $this->generateUrl('app_magnet_reimprimer');
    }
}
