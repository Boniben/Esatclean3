<?php

namespace App\Controller;

use App\Entity\Contrat;
use App\Entity\SommaireRubrique;
use App\Repository\ContratRepository;
use App\Repository\SommaireRubriqueRepository;
use App\Service\Sommaire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin des sommaires : rubriques fixes (A, B, C…), lignes de chaque sommaire,
 * liste des sommaires à réimprimer.
 */
#[Route('/admin/sommaire')]
#[IsGranted('ROLE_ADMIN')]
final class SommaireController extends AbstractController
{
    public function __construct(
        private SommaireRubriqueRepository $rubriques,
        private ContratRepository $contrats,
        private EntityManagerInterface $em,
    ) {
    }

    /** Rubriques fixes communes à tous les sommaires. */
    #[Route('', name: 'app_sommaire_admin', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('sommaire/index.html.twig', [
            'rubriques' => $this->rubriques->findOrdonnees(),
        ]);
    }

    /** Sommaires à réimprimer (voyant rouge). */
    #[Route('/reimpression', name: 'app_sommaire_reimpression', methods: ['GET'])]
    public function reimpression(): Response
    {
        return $this->render('sommaire/reimpression.html.twig', [
            'aReimprimer' => array_values(array_filter($this->contratsAvecFiches(), fn (Contrat $c) => $c->isSommaireAReimprimer())),
        ]);
    }

    /** Liste des contrats pour modifier les lignes de leur sommaire. */
    #[Route('/lignes', name: 'app_sommaire_lignes', methods: ['GET'])]
    public function lignes(): Response
    {
        return $this->render('sommaire/lignes.html.twig', [
            'contrats' => $this->contratsAvecFiches(),
        ]);
    }

    /** @return Contrat[] contrats actifs ayant au moins une fiche, triés client / site / numéro */
    private function contratsAvecFiches(): array
    {
        $liste = array_filter(
            $this->contrats->findBy(['actif' => true]),
            fn (Contrat $c) => $c->getInterventions()->count() > 0
        );
        usort($liste, fn (Contrat $a, Contrat $b) => [$a->getSitesClient()->getClient()->getNom(), $a->getSitesClient()->getNom(), $a->getNumero()]
            <=> [$b->getSitesClient()->getClient()->getNom(), $b->getSitesClient()->getNom(), $b->getNumero()]);

        return $liste;
    }

    #[Route('/rubrique/new', name: 'app_sommaire_rubrique_new', methods: ['POST'])]
    public function rubriqueNew(Request $request): Response
    {
        $titre = trim($request->getPayload()->getString('titre'));
        if ($this->isCsrfTokenValid('sommaire_rubrique', $request->getPayload()->getString('_token')) && $titre !== '') {
            $liste = $this->rubriques->findOrdonnees();
            $r = (new SommaireRubrique())->setTitre(mb_strtoupper($titre))->setPosition(count($liste) + 1);
            $this->em->persist($r);
            $this->signalerTous('Rubrique ajoutée : '.$r->getTitre());
            $this->em->flush();
            $this->addFlash('success', 'Rubrique ajoutée. Les sommaires sont à réimprimer.');
        }

        return $this->redirectToRoute('app_sommaire_admin', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/rubrique/{id}/edit', name: 'app_sommaire_rubrique_edit', methods: ['POST'])]
    public function rubriqueEdit(Request $request, SommaireRubrique $rubrique): Response
    {
        $titre = mb_strtoupper(trim($request->getPayload()->getString('titre')));
        if ($this->isCsrfTokenValid('sommaire_rubrique', $request->getPayload()->getString('_token')) && $titre !== '' && $titre !== $rubrique->getTitre()) {
            $ancien = $rubrique->getTitre();
            $rubrique->setTitre($titre);
            $this->signalerTous('Rubrique renommée : '.$ancien.' → '.$titre);
            $this->em->flush();
            $this->addFlash('success', 'Rubrique renommée. Les sommaires sont à réimprimer.');
        }

        return $this->redirectToRoute('app_sommaire_admin', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/rubrique/{id}/deplacer', name: 'app_sommaire_rubrique_deplacer', methods: ['POST'])]
    public function rubriqueDeplacer(Request $request, SommaireRubrique $rubrique): Response
    {
        if ($this->isCsrfTokenValid('sommaire_rubrique', $request->getPayload()->getString('_token'))) {
            $liste = $this->rubriques->findOrdonnees();
            $i = array_search($rubrique, $liste, true);
            $j = $request->getPayload()->getString('sens') === 'haut' ? $i - 1 : $i + 1;
            if ($i !== false && isset($liste[$j])) {
                [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
                foreach ($liste as $n => $r) {
                    $r->setPosition($n + 1);
                }
                $this->signalerTous('Ordre des rubriques modifié');
                $this->em->flush();
            }
        }

        return $this->redirectToRoute('app_sommaire_admin', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/rubrique/{id}/delete', name: 'app_sommaire_rubrique_delete', methods: ['POST'])]
    public function rubriqueDelete(Request $request, SommaireRubrique $rubrique): Response
    {
        if ($rubrique->isListeZones()) {
            $this->addFlash('danger', 'La rubrique de la liste des zones ne peut pas être supprimée (on peut la renommer).');
        } elseif ($this->isCsrfTokenValid('sommaire_rubrique', $request->getPayload()->getString('_token'))) {
            $this->signalerTous('Rubrique supprimée : '.$rubrique->getTitre());
            $this->em->remove($rubrique);
            $this->em->flush();
            foreach ($this->rubriques->findOrdonnees() as $n => $r) {
                $r->setPosition($n + 1);
            }
            $this->em->flush();
            $this->addFlash('success', 'Rubrique supprimée. Les sommaires sont à réimprimer.');
        }

        return $this->redirectToRoute('app_sommaire_admin', [], Response::HTTP_SEE_OTHER);
    }

    /** Toutes les lignes d'un sommaire sur un seul écran : position, complément, détail. */
    #[Route('/contrat/{id}', name: 'app_sommaire_contrat', methods: ['GET', 'POST'])]
    public function contrat(Request $request, Contrat $contrat, Sommaire $sommaire): Response
    {
        $points = $sommaire->fiches($contrat);

        if ($request->isMethod('POST') && $this->isCsrfTokenValid('sommaire_contrat'.$contrat->getId(), $request->getPayload()->getString('_token'))) {
            $data = $request->getPayload()->all();
            $positions = [];
            foreach ($points as $p) {
                $fiche = $p['intervention'];
                $id    = $fiche->getId();
                $fiche->setSommaireComplement($data['complement'][$id] ?? null);
                $fiche->setSommaireDetail($data['detail'][$id] ?? null);
                $pos = $data['position'][$id] ?? '';
                $positions[] = [is_numeric($pos) ? (float) $pos : $p['num'], $p['num'], $fiche];
            }
            usort($positions, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $nouvelOrdre = array_column($positions, 2);
            if ($nouvelOrdre !== array_column($points, 'intervention')) {
                $sommaire->figerOrdre($nouvelOrdre);
            }
            $this->em->flush();
            $this->addFlash('success', 'Sommaire enregistré.');

            return $this->redirectToRoute('app_sommaire_contrat', ['id' => $contrat->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sommaire/contrat.html.twig', [
            'contrat' => $contrat,
            'points'  => $points,
        ]);
    }

    /** Toute modification des rubriques fixes passe les sommaires des contrats actifs (avec fiches) en rouge. */
    private function signalerTous(string $raison): void
    {
        foreach ($this->contrats->findBy(['actif' => true]) as $c) {
            if ($c->getInterventions()->count() > 0) {
                $c->signalerSommaireModifie($raison);
            }
        }
    }
}
