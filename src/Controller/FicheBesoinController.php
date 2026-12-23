<?php

namespace App\Controller;

use App\Entity\Contrat;
use App\Entity\User;
use App\Repository\ClientRepository;
use App\Repository\JourDeLaSemaineRepository;
use App\Service\FicheBesoin;
use App\Service\SuiviChargement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fiche des besoins au chargement d'une prestation : on choisit un client, un contrat et une
 * plage horaire, on enregistre les quantités à emporter, puis on imprime.
 * Consultation et impression ouvertes à tous ; choix des fiches et quantités : moniteurs et admin.
 */
#[Route('/fiche-besoin')]
final class FicheBesoinController extends AbstractController
{
    public function __construct(private readonly FicheBesoin $ficheBesoin, private readonly SuiviChargement $suivi)
    {
    }

    /** Menu en quatre étapes : client, contrat, plage horaire, fiches d'intervention à prendre. */
    #[Route('', name: 'app_fiche_besoin', methods: ['GET'])]
    public function index(Request $request, ClientRepository $clients, JourDeLaSemaineRepository $jours): Response
    {
        $contratsParClient = [];
        $liste = $clients->findBy(['actif' => true], ['nom' => 'ASC']);
        foreach ($liste as $c) {
            $contratsParClient[$c->getId()] = [];
            foreach ($c->getSitesClients() as $site) {
                foreach ($site->isActif() ? $site->getContrats() : [] as $contrat) {
                    if ($contrat->isActif()) {
                        $contratsParClient[$c->getId()][] = $contrat;
                    }
                }
            }
        }

        $clientId = $request->query->getInt('client');
        $client = isset($contratsParClient[$clientId]) ? $clients->find($clientId) : null;
        $contrats = $client ? $contratsParClient[$clientId] : [];
        $contrat = null;
        foreach ($contrats as $c) {
            // Un seul contrat : pas besoin de le choisir.
            if (count($contrats) === 1 || $c->getId() === $request->query->getInt('contrat')) {
                $contrat = $c;
            }
        }

        if ($contrat) {
            $this->suivi->verifier($contrat);
        }
        $selection = $contrat && $this->isGranted('ROLE_MONITEUR') ? $this->ficheBesoin->prestation($contrat, $request->query->getInt('jour'), $request->query->getString('debut')) : null;
        // Retour depuis la fiche : on retrouve les fiches qui étaient cochées.
        $coches = array_map('intval', $request->query->all('fiches'));

        return $this->render('fiche_besoin/index.html.twig', [
            'selection' => $selection,
            'coches' => $coches ?: ($selection ? $this->suivi->fichesCochees($selection, $this->suivi->chargement($contrat, $selection['prestation']['jourId'], $selection['prestation']['debut'])) : []),
            'clients' => $liste,
            'contratsParClient' => $contratsParClient,
            'client' => $client,
            'contrats' => $contrats,
            'contrat' => $contrat,
            'jours' => $jours->findBy([], ['id' => 'ASC']),
            'prestations' => $contrat ? $this->suivi->prestations($contrat) : [],
            'sansHoraire' => $contrat ? $this->ficheBesoin->fichesSansHoraire($contrat) : [],
        ]);
    }

    #[Route('/{id}/{jour}/{debut}', name: 'app_fiche_besoin_show', requirements: ['id' => '\d+', 'jour' => '\d+', 'debut' => '\d{2}:\d{2}'], methods: ['GET', 'POST'])]
    public function show(Request $request, Contrat $contrat, int $jour, string $debut, JourDeLaSemaineRepository $jours): Response
    {
        if (!$request->isMethodSafe()) {
            $this->denyAccessUnlessGranted('ROLE_MONITEUR');
        }
        $selection = $this->ficheBesoin->prestation($contrat, $jour, $debut);
        if (!$selection) {
            throw $this->createNotFoundException('Aucune prestation ne commence à cet horaire.');
        }

        if ($request->isMethodSafe()) {
            $this->suivi->verifier($contrat);
        }
        $chargement = $this->suivi->chargement($contrat, $jour, $debut);

        // Fiches cochées à l'étape précédente ; sinon le choix enregistré ou toutes celles de la plage.
        $fiches = $selection['prestation']['fiches'] + $selection['autres'];
        $coches = $this->isGranted('ROLE_MONITEUR') ? array_flip(array_map('intval', $request->query->all('fiches'))) : [];
        $retenues = array_intersect_key($fiches, $coches) ?: array_intersect_key($fiches, array_flip($this->suivi->fichesCochees($selection, $chargement)));
        $ids = array_keys($retenues);
        usort($retenues, fn (array $a, array $b) => [$a['debut'], $a['fin'], $a['zone']] <=> [$b['debut'], $b['fin'], $b['zone']]);
        $besoins = $this->ficheBesoin->besoins(array_column($retenues, 'fiche'));
        $jourDeLaSemaine = $jours->find($jour);

        if ($request->isMethod('POST')) {
            if ($this->isCsrfTokenValid('fiche_chargement'.$contrat->getId(), $request->getPayload()->getString('_token'))) {
                $user = $this->getUser();
                $this->suivi->enregistrer($contrat, $jourDeLaSemaine, $selection, $ids, $besoins, $request->getPayload()->all('quantites'), $user instanceof User ? $user : null);
                $this->addFlash('success', 'Quantités enregistrées.');
            } else {
                $this->addFlash('danger', 'Quantités non enregistrées : la page était ouverte depuis trop longtemps, recommencez.');
            }

            return $this->redirectToRoute('app_fiche_besoin_show', ['id' => $contrat->getId(), 'jour' => $jour, 'debut' => $debut], Response::HTTP_SEE_OTHER);
        }

        $quantites = $this->suivi->quantites($chargement);
        $cles = array_merge(...array_map(fn (array $r) => array_column($r['elements'], 'cle'), array_values($besoins)));

        return $this->render('fiche_besoin/show.html.twig', [
            'contrat' => $contrat,
            'jour' => $jourDeLaSemaine,
            'plageDebut' => $debut,
            'debut' => min(array_column($retenues, 'debut')),
            'fin' => max(array_column($retenues, 'fin')),
            'retenues' => $retenues,
            'chargement' => $chargement,
            'quantites' => $quantites,
            // Éléments chargés avant et dont la prestation n'a plus besoin.
            'inutiles' => $chargement ? $chargement->getLignes()->filter(fn ($l) => $l->getQuantite() && !in_array(FicheBesoin::cle($l->getNecessaire(), $l->getMeoProduit()), $cles, true)) : [],
            'nbNouveaux' => $chargement ? count(array_diff($cles, array_keys($quantites))) : 0,
            'nbElements' => count($cles),
            'pages' => $this->ficheBesoin->pages($besoins, count($retenues)),
        ]);
    }
}
