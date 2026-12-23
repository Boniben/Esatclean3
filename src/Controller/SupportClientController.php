<?php

namespace App\Controller;

use App\Entity\SupportClient;
use App\Entity\TypeSupport;
use App\Entity\ZonesClient;
use App\Form\SupportClientType;
use App\Repository\SupportClientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/support/client')]
final class SupportClientController extends AbstractController
{
    #[Route(name: 'app_support_client_index', methods: ['GET'])]
    public function index(SupportClientRepository $supportClientRepository): Response
    {
        return $this->render('support_client/index.html.twig', [
            'support_clients' => $supportClientRepository->findAll(),
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/new/{zone_id}', name: 'app_support_client_new', methods: ['GET', 'POST'], defaults: ['zone_id' => null])]
    public function new(Request $request, EntityManagerInterface $entityManager, ?int $zone_id = null): Response
    {
        // Récupérer la zone
        $zone = null;
        if ($zone_id) {
            $zone = $entityManager->getRepository(ZonesClient::class)->find($zone_id);
        }

        // POST : créer les supports sélectionnés
        if ($request->isMethod('POST')) {
            $typeSupportIds = $request->request->all('type_support_ids');
            $valeurs = $request->request->all('valeurs'); // seulement les supports comptés, les autres restent à 1
            $zoneId = $request->request->get('zone_id');
            $postZone = $entityManager->getRepository(ZonesClient::class)->find($zoneId);

            // Persiste les supports cochés (s'il y en a)
            if ($postZone && !empty($typeSupportIds)) {
                $typeSupportRepo = $entityManager->getRepository(\App\Entity\TypeSupport::class);
                $count = 0;
                foreach ($typeSupportIds as $tsId) {
                    $typeSupport = $typeSupportRepo->find($tsId);
                    if ($typeSupport && $typeSupport->isActif()) {
                        $supportClient = new SupportClient();
                        $supportClient->setZonesClient($postZone);
                        $supportClient->setTypeSupport($typeSupport);
                        $valeur = SupportClient::lireValeur((string) ($valeurs[$tsId] ?? ''), $typeSupport->getUnite());
                        if ($valeur !== null) {
                            $supportClient->compter($valeur);
                        }
                        $entityManager->persist($supportClient);
                        $count++;
                    }
                }
                $entityManager->flush();
                $this->addFlash('success', sprintf('%d support(s) ajouté(s) à la zone « %s ».', $count, $postZone->getNom()));
            } elseif (!$postZone) {
                $this->addFlash('warning', 'Zone introuvable, aucun support ajouté.');
            }

            // Redirection après POST vers la page de la zone
            $targetZone = $postZone ?? $zone;
            if ($targetZone) {
                return $this->redirectToRoute('app_zones_client_show', ['id' => $targetZone->getId()], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
        }

        // IDs déjà assignés à la zone
        $assignedIds = [];
        if ($zone) {
            foreach ($zone->getSupportsActifs() as $sc) {
                $assignedIds[] = $sc->getTypeSupport()->getId();
            }
        }

        $allTypeSupports = $entityManager->getRepository(\App\Entity\TypeSupport::class)->findAllActif();

        $availableTypeSupports = array_filter($allTypeSupports, fn($ts) => !in_array($ts->getId(), $assignedIds));

        return $this->render('support_client/new.html.twig', [
            'zone'                  => $zone,
            'availableTypeSupports' => array_values($availableTypeSupports),
            'blocs'                 => self::grouperParDescription(array_values($availableTypeSupports)),
        ]);
    }

    /**
     * Blocs de la page « Ajouter des supports », repérés par les mots de la description du type :
     * l'ordre compte (un type va dans le premier bloc dont un mot est trouvé). « structure » passe
     * après les vitres, car une vitre est décrite « surface vitrée, structure, … ».
     */
    public const BLOCS = [
        'partout'    => ['titre' => '1 · Partout (présélectionnés)', 'mots' => ['partout', 'obligatoire']],
        'sol'        => ['titre' => '2 · Sols', 'mots' => ['sol']],
        'vitre'      => ['titre' => '4 · Surfaces vitrées', 'mots' => ['vitr']],
        'structure'  => ['titre' => '3 · Détails de structure', 'mots' => ['structure']],
        'sanitaire'  => ['titre' => 'Ameublement sanitaire', 'mots' => ['sanitaire']],
        'ameublement'=> ['titre' => 'Ameublement', 'mots' => ['ameublement']],
        'objet'      => ['titre' => '6 · Objets', 'mots' => ['objet']],
    ];

    /**
     * @param TypeSupport[] $types
     * @return array<string, TypeSupport[]> clés de BLOCS + 'autres'
     */
    public static function grouperParDescription(array $types): array
    {
        $blocs = array_fill_keys([...array_keys(self::BLOCS), 'autres'], []);
        foreach ($types as $ts) {
            $texte = self::normaliser((string) $ts->getDescription());
            $cle = 'autres';
            foreach (self::BLOCS as $k => $b) {
                // mot en début de mot (« vitr » trouve « vitre », « vitrée »… ; « sol » ne trouve pas « console »)
                $motifs = array_map(fn ($mot) => $mot === 'sol' ? 'sols?\\b' : preg_quote($mot, '/'), $b['mots']);
                $motif = '/\\b(?:'.implode('|', $motifs).')/u';
                if (preg_match($motif, $texte)) {
                    $cle = $k;
                    break;
                }
            }
            $blocs[$cle][] = $ts;
        }
        foreach ($blocs as &$liste) {
            usort($liste, fn ($a, $b) => strcasecmp(self::normaliser((string) $a->getNom()), self::normaliser((string) $b->getNom())));
        }

        return $blocs;
    }

    private static function normaliser(string $t): string
    {
        $t = mb_strtolower($t);

        return strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe']);
    }

    /** Enregistre le nombre ou la surface d'un support, depuis la page de la zone. */
    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{id}/compter', name: 'app_support_client_compter', methods: ['POST'])]
    public function compter(Request $request, SupportClient $supportClient, EntityManagerInterface $entityManager): JsonResponse
    {
        if (!$this->isCsrfTokenValid('compter_supports', $request->getPayload()->getString('_token'))) {
            return new JsonResponse(['erreur' => 'Jeton invalide'], Response::HTTP_FORBIDDEN);
        }
        $valeur = SupportClient::lireValeur($request->getPayload()->getString('valeur'), $supportClient->getTypeSupport()->getUnite());
        if ($valeur === null) {
            return new JsonResponse(['erreur' => 'Valeur non valable'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $supportClient->compter($valeur);
        $entityManager->flush();

        return new JsonResponse(['libelle' => $supportClient->getLibelleValeur()]);
    }

    #[Route('/{id}', name: 'app_support_client_show', methods: ['GET'])]
    public function show(SupportClient $supportClient): Response
    {
        return $this->render('support_client/show.html.twig', [
            'support_client' => $supportClient,
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{id}/edit', name: 'app_support_client_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SupportClient $supportClient, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SupportClientType::class, $supportClient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $clientId = $supportClient->getZonesClient()->getSitesClient()->getClient()->getId();
            return $this->redirectToRoute('app_client_show', ['id' => $clientId], Response::HTTP_SEE_OTHER);
        }

        return $this->render('support_client/edit.html.twig', [
            'support_client' => $supportClient,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{id}', name: 'app_support_client_delete', methods: ['POST'])]
    public function delete(Request $request, SupportClient $supportClient, EntityManagerInterface $entityManager): Response
    {
        $zone = $supportClient->getZonesClient();
        $zoneId = $zone->getId();
        if ($this->isCsrfTokenValid('delete' . $supportClient->getId(), $request->getPayload()->getString('_token'))) {
            $nbFiches = $supportClient->getSuppInters()->count();
            $nom = $supportClient->getTypeSupport()?->getNom();

            if ($nbFiches > 0) {
                // Utilisé dans des fiches : on archive pour garder la trace,
                // les fiches concernées passent en rouge (Intervention::getIncoherences).
                $supportClient->setActif(false);
                $supportClient->setDateArchivage(new \DateTime());
                $this->addFlash('warning', sprintf(
                    'Support « %s » retiré de la zone. Il figure encore sur %d fiche(s) d\'intervention, signalée(s) par un voyant rouge.',
                    $nom,
                    $nbFiches
                ));
            } else {
                $entityManager->remove($supportClient);
                $this->addFlash('success', sprintf('Support « %s » supprimé de la zone.', $nom));
            }
            $entityManager->flush();
        }
        return $this->redirectToRoute('app_support_client_new', ['zone_id' => $zoneId], Response::HTTP_SEE_OTHER);
    }
}
