<?php

namespace App\Controller;

use App\Entity\Contrat;
use App\Repository\ClientRepository;
use App\Repository\JourDeLaSemaineRepository;
use App\Service\FicheBesoin;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Fiche besoin d'une prestation : on choisit un client, un contrat et une plage horaire,
 * puis on imprime la liste de ce qu'il faut emporter.
 * Réservé aux moniteurs et à l'admin.
 */
#[Route('/fiche-besoin')]
#[IsGranted('ROLE_MONITEUR')]
final class FicheBesoinController extends AbstractController
{
    public function __construct(private readonly FicheBesoin $ficheBesoin)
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

        $selection = $contrat ? $this->ficheBesoin->prestation($contrat, $request->query->getInt('jour'), $request->query->getString('debut')) : null;
        // Retour depuis la fiche : on retrouve les fiches qui étaient cochées.
        $coches = array_map('intval', $request->query->all('fiches'));

        return $this->render('fiche_besoin/index.html.twig', [
            'selection' => $selection,
            'coches' => $coches ?: array_keys($selection['prestation']['fiches'] ?? []),
            'clients' => $liste,
            'contratsParClient' => $contratsParClient,
            'client' => $client,
            'contrats' => $contrats,
            'contrat' => $contrat,
            'jours' => $jours->findBy([], ['id' => 'ASC']),
            'prestations' => $contrat ? $this->ficheBesoin->prestations($contrat) : [],
            'sansHoraire' => $contrat ? $this->ficheBesoin->fichesSansHoraire($contrat) : [],
        ]);
    }

    #[Route('/{id}/{jour}/{debut}', name: 'app_fiche_besoin_show', requirements: ['id' => '\d+', 'jour' => '\d+', 'debut' => '\d{2}:\d{2}'], methods: ['GET'])]
    public function show(Request $request, Contrat $contrat, int $jour, string $debut, JourDeLaSemaineRepository $jours): Response
    {
        $selection = $this->ficheBesoin->prestation($contrat, $jour, $debut);
        if (!$selection) {
            throw $this->createNotFoundException('Aucune prestation ne commence à cet horaire.');
        }

        // Fiches cochées à l'étape précédente ; sans sélection, toutes celles de la plage.
        $coches = array_flip(array_map('intval', $request->query->all('fiches')));
        $retenues = array_intersect_key($selection['prestation']['fiches'] + $selection['autres'], $coches) ?: $selection['prestation']['fiches'];
        usort($retenues, fn (array $a, array $b) => [$a['debut'], $a['fin'], $a['zone']] <=> [$b['debut'], $b['fin'], $b['zone']]);
        $besoins = $this->ficheBesoin->besoins(array_column($retenues, 'fiche'));

        return $this->render('fiche_besoin/show.html.twig', [
            'contrat' => $contrat,
            'jour' => $jours->find($jour),
            'plageDebut' => $debut,
            'debut' => min(array_column($retenues, 'debut')),
            'fin' => max(array_column($retenues, 'fin')),
            'retenues' => $retenues,
            'nbElements' => array_sum(array_map(fn (array $r) => count($r['elements']), $besoins)),
            'pages' => $this->ficheBesoin->pages($besoins, count($retenues)),
        ]);
    }
}
