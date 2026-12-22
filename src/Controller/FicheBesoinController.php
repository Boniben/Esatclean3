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

/**
 * Fiche besoin d'une prestation : on choisit un client, un contrat et une plage horaire,
 * puis on imprime la liste de ce qu'il faut emporter.
 * Lecture et impression ouvertes à tous, comme les fiches d'intervention.
 */
#[Route('/fiche-besoin')]
final class FicheBesoinController extends AbstractController
{
    public function __construct(private readonly FicheBesoin $ficheBesoin)
    {
    }

    /** Menu en trois étapes : client, contrat, plage horaire. */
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

        return $this->render('fiche_besoin/index.html.twig', [
            'clients' => $liste,
            'contratsParClient' => $contratsParClient,
            'client' => $client,
            'contrats' => $contrats,
            'contrat' => $contrat,
            'jours' => $jours->findBy([], ['id' => 'ASC']),
            'planning' => $contrat ? $this->ficheBesoin->planning($contrat) : [],
            'sansHoraire' => $contrat ? $this->ficheBesoin->fichesSansHoraire($contrat) : [],
        ]);
    }

    #[Route('/{id}/{jour}/{heure}', name: 'app_fiche_besoin_show', requirements: ['id' => '\d+', 'jour' => '\d+', 'heure' => '\d{2}:\d{2}'], methods: ['GET'])]
    public function show(Request $request, Contrat $contrat, int $jour, string $heure, JourDeLaSemaineRepository $jours): Response
    {
        $toutes = $this->ficheBesoin->fichesDuJour($contrat, $jour, $heure);
        $choisir = fn (callable $critere): array => array_values(array_filter($toutes, $critere));
        $defaut = $choisir(fn (array $f) => $f['debut'] === $heure);
        if (!$defaut) {
            throw $this->createNotFoundException('Aucune zone ne commence à cet horaire.');
        }

        // Par défaut, les zones qui commencent à l'horaire choisi ; on peut en cocher ou décocher à l'écran.
        $coches = array_map('intval', $request->query->all('zones'));
        $retenues = $choisir(fn (array $f) => in_array($f['fiche']->getId(), $coches, true)) ?: $defaut;
        $besoins = $this->ficheBesoin->besoins(array_column($retenues, 'fiche'));

        return $this->render('fiche_besoin/show.html.twig', [
            'contrat' => $contrat,
            'jour' => $jours->find($jour)?->getNom(),
            'heure' => $heure,
            'toutes' => $toutes,
            'retenues' => $retenues,
            'nbElements' => array_sum(array_map(fn (array $r) => count($r['elements']), $besoins)),
            'pages' => $this->ficheBesoin->pages($besoins, count($retenues)),
        ]);
    }
}
