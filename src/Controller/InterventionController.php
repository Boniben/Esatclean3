<?php

namespace App\Controller;

use App\Entity\Actions;
use App\Entity\ElementSecurite;
use App\Entity\Contrat;
use App\Entity\Intervention;
use App\Entity\User;
use App\Entity\JourDeLaSemaine;
use App\Entity\Plage;
use App\Entity\SupportClient;
use App\Entity\SuppInter;
use App\Entity\Vigilance;
use App\Entity\VigilanceIntervention;
use App\Form\InterventionType;
use App\Repository\ActionsRepository;
use App\Repository\ElementSecuriteRepository;
use App\Repository\InterventionRepository;
use App\Repository\RemplacementProduitRepository;
use App\Repository\JourDeLaSemaineRepository;
use App\Repository\VigilanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/intervention')]
final class InterventionController extends AbstractController
{
    #[Route(name: 'app_intervention_index', methods: ['GET'])]
    public function index(Request $request, InterventionRepository $interventionRepository, RemplacementProduitRepository $remplacementRepository): Response
    {
        $toutes = $interventionRepository->findAll();
        // Tri : client, site, zone
        usort($toutes, function (Intervention $a, Intervention $b) {
            $cle = fn(Intervention $i) => mb_strtolower(sprintf('%s|%s|%s',
                $i->getZonesClient()?->getSitesClient()?->getClient()?->getNom(),
                $i->getZonesClient()?->getSitesClient()?->getNom(),
                $i->getZonesClient()?->getNom()
            ));
            return $cle($a) <=> $cle($b);
        });

        // Les fiches d'un contrat désactivé sont archivées : rien à mettre à jour.
        // Rouge = à corriger, orange = mise à jour automatique (remplacement de produit) à vérifier.
        $rouges  = array_values(array_filter($toutes, fn(Intervention $i) => $i->getEtatVoyant() === 'rouge'));
        $oranges = array_values(array_filter($toutes, fn(Intervention $i) => $i->getEtatVoyant() === 'orange'));
        $afficherTout = $request->query->getBoolean('tout');
        $voir = $request->query->getString('voir'); // '', 'rouge' ou 'orange'

        // Filtre « Remplacement P.07 → P.21 » : fiches qui ont encore une alerte de ce remplacement
        $remplacements = [];
        foreach ($remplacementRepository->findValides() as $r) {
            $nb = count(array_filter(array_merge($rouges, $oranges), fn(Intervention $i) => in_array($r->getId(), $i->getRemplacementsConcernes(), true)));
            if ($nb > 0) {
                $remplacements[] = ['r' => $r, 'nb' => $nb];
            }
        }
        $remplacementId = $request->query->getInt('remplacement');

        if ($afficherTout) {
            $liste = $toutes;
        } elseif ($voir === 'rouge') {
            $liste = $rouges;
        } elseif ($voir === 'orange') {
            $liste = $oranges;
        } else {
            $liste = array_merge($rouges, $oranges); // les rouges d'abord
        }
        if ($remplacementId) {
            $liste = array_values(array_filter($liste, fn(Intervention $i) => in_array($remplacementId, $i->getRemplacementsConcernes(), true)));
        }

        return $this->render('intervention/index.html.twig', [
            'interventions'  => $liste,
            'afficherTout'   => $afficherTout,
            'voir'           => $voir,
            'nbTotal'        => count($toutes),
            'nbACorriger'    => count($rouges),
            'nbAVerifier'    => count($oranges),
            'remplacements'  => $remplacements,
            'remplacementId' => $remplacementId,
        ]);
    }

    /**
     * Crée une nouvelle intervention.
     *
     * Supporte 4 modes d'entrée via paramètres URL :
     * 1. ?client_id=X          → Pré-remplit uniquement le client
     * 2. ?sites_client_id=X    → Pré-remplit client + site
     * 3. ?contrat_id=X         → Pré-remplit client + site + contrat
     * 4. ?zones_client_id=X    → Pré-remplit client + site + contrat + zone
     *
     * Sans paramètres : formulaire vierge avec listes déroulantes dynamiques (AJAX/Stimulus)
     */
    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/new', name: 'app_intervention_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, JourDeLaSemaineRepository $jourRepository, ActionsRepository $actionsRepository, VigilanceRepository $vigilanceRepository, ElementSecuriteRepository $elementSecuriteRepository): Response
    {
        $intervention = new Intervention();

        // Récupération des paramètres d'URL pour la pré-sélection
        $clientId = $request->query->get('client_id');
        $sitesClientId = $request->query->get('sites_client_id');
        $contratId = $request->query->get('contrat_id');
        $zonesClientId = $request->query->get('zones_client_id');

        // Pas de nouvelle fiche sur un contrat désactivé
        if ($contratId && ($c = $entityManager->getRepository(Contrat::class)->find($contratId)) && !$c->isActif()) {
            $this->addFlash('warning', sprintf('Le contrat « %s » est désactivé : réactivez-le pour créer une fiche.', $c->getNumero()));

            return $this->redirectToRoute('app_contrat_show', ['id' => $c->getId()]);
        }

        // Création du formulaire avec les paramètres
        $form = $this->createForm(InterventionType::class, $intervention, [
            'client_id' => $clientId,
            'sites_client_id' => $sitesClientId,
            'contrat_id' => $contratId,
            'zones_client_id' => $zonesClientId,
            'em' => $entityManager,
        ]);
        $form->handleRequest($request);

        // Date de la fiche préremplie avec la date du jour (modifiable avant d'enregistrer)
        if (!$form->isSubmitted()) {
            $form->get('dateCreation')->setData(new \DateTime('today'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->appliquerRedacteur($intervention);
            $entityManager->persist($intervention);

            // Traitement des plages horaires
            $plageData = $request->request->all('plage') ?? [];
            foreach ($plageData as $jourId => $periods) {
                $jour = $jourRepository->find($jourId);
                if (!$jour) continue;
                foreach (['matin', 'apmidi'] as $period) {
                    $debut = $periods[$period]['debut'] ?? '';
                    $fin   = $periods[$period]['fin']   ?? '';
                    if ($debut !== '' && $fin !== '') {
                        $plage = new Plage();
                        $plage->setHeureDebut(new \DateTime($debut));
                        $plage->setHeureFin(new \DateTime($fin));
                        $plage->setIntervention($intervention);
                        $plage->setJourDeLaSemaine($jour);
                        $entityManager->persist($plage);
                    }
                }
            }

            $entityManager->flush();

            // Traitement des supports et actions
            $this->persistSuppInterData($request, $intervention, $entityManager);

            // Traitement des vigilances
            $this->persistVigilanceData($request, $intervention, $entityManager);

            // Traitement des éléments de sécurité
            $this->persistElementSecuriteData($request, $intervention, $entityManager);

            $contrat = $intervention->getContrat();
            if ($contrat) {
                return $this->redirectToRoute('app_contrat_show', ['id' => $contrat->getId()], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('app_intervention_index', [], Response::HTTP_SEE_OTHER);
        }

        $jours = $jourRepository->findBy([], ['id' => 'ASC']);

        $zone = $zonesClientId
            ? $entityManager->getRepository(\App\Entity\ZonesClient::class)->find($zonesClientId)
            : null;

        return $this->render('intervention/new.html.twig', [
            'intervention'     => $intervention,
            'form'             => $form,
            'jours'            => $jours,
            'plagesMap'        => [],
            'actionsJson'      => $this->buildActionsJson($actionsRepository),
            'suppInterJson'    => 'null',
            'initialZoneId'    => $zonesClientId,
            'zone'             => $zone,
            'vigilances'           => $vigilanceRepository->findAllActif(),
            'vigilanceDataJson'    => '[]',
            'elementSecurites'     => $elementSecuriteRepository->findAllActif(),
            'esNomMap'             => $elementSecuriteRepository->findNomMap(),
            'elementSecuriteJson'  => '[]',
        ]);
    }

    #[Route('/{id}', name: 'app_intervention_show', methods: ['GET'])]
    public function show(Intervention $intervention, JourDeLaSemaineRepository $jourRepo): Response
    {
        // Jours de la semaine triés par id (Lundi=1 ... Vendredi=5)
        $jours = $jourRepo->findBy([], ['id' => 'ASC']);

        // Plages organisées par jour
        $plagesByDay = [];
        foreach ($intervention->getPlages() as $plage) {
            $dayId = $plage->getJourDeLaSemaine()?->getId();
            if ($dayId !== null) {
                $plagesByDay[$dayId][] = $plage;
            }
        }
        foreach ($plagesByDay as &$dp) {
            usort($dp, fn($a, $b) => $a->getHeureDebut() <=> $b->getHeureDebut());
        }
        unset($dp);

        // SuppInters triés par ordre
        $sortedSuppInters = $intervention->getSuppInters()->toArray();
        usort($sortedSuppInters, fn($a, $b) => ($a->getOrdre() ?? 0) <=> ($b->getOrdre() ?? 0));

        // Actions uniques par ordre SuppInterActions + mapping suppInter → ordres + autresFrequences
        $uniqueActions    = [];   // ordre => action entity
        $suppInterCardNums = [];  // siId  => [ordres]
        $freqGrouped      = [];  // clé tache|||frequence => {tache, supports[], frequence}

        foreach ($sortedSuppInters as $si) {
            $siOrdres   = [];
            $supportNom = $si->getSupportClient()?->getTypeSupport()?->getNom() ?? '—';

            foreach ($si->getSuppInterActions() as $sia) {
                $ordre = $sia->getOrdre() ?? 0;
                if (!isset($uniqueActions[$ordre])) {
                    $uniqueActions[$ordre] = $sia->getAction();
                }
                $siOrdres[] = $ordre;

                // Autres fréquences : regroupées par tâche + fréquence, supports listés
                if ($sia->getFrequence()) {
                    $action   = $sia->getAction();
                    $tacheNom = null;
                    foreach ($action->getNecessaire() as $nec) {
                        if ($nec->getTypeNecessaire()?->getId() == 4) {
                            $tacheNom = $nec->getNom();
                            break;
                        }
                    }
                    $tacheNom = $tacheNom ?? ('Action #' . $action->getId());
                    $key = $tacheNom . '|||' . $sia->getFrequence();
                    if (!isset($freqGrouped[$key])) {
                        $freqGrouped[$key] = ['tache' => $tacheNom, 'supports' => [], 'frequence' => $sia->getFrequence()];
                    }
                    if (!in_array($supportNom, $freqGrouped[$key]['supports'])) {
                        $freqGrouped[$key]['supports'][] = $supportNom;
                    }
                }
            }
            sort($siOrdres);
            $suppInterCardNums[$si->getId()] = $siOrdres;
        }
        $autresFrequences = array_values($freqGrouped);
        ksort($uniqueActions);

        // Construction des cartes : carte 0 (Sécuriser) toujours en premier
        $allCards   = [];
        $allCards[] = ['type' => 'securiser'];
        foreach ($uniqueActions as $ordre => $action) {
            $allCards[] = ['type' => 'action', 'num' => $ordre, 'action' => $action];
        }

        // Pagination : page 1 = en-tête, planning, photo de zone + vigilances,
        // supports et flèches en bas ; les cartes (Sécuriser + actions) suivent,
        // 9 par page (3 lignes de 3).
        $cardPages  = array_chunk($allCards, 9);
        $totalPages = 1 + count($cardPages);

        return $this->render('intervention/show.html.twig', [
            'intervention'      => $intervention,
            'jours'             => $jours,
            'plagesByDay'       => $plagesByDay,
            'sortedSuppInters'  => $sortedSuppInters,
            'suppInterCardNums' => $suppInterCardNums,
            'autresFrequences'  => $autresFrequences,
            'cardPages'         => $cardPages,
            'totalPages'        => $totalPages,
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{id}/edit', name: 'app_intervention_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Intervention $intervention, EntityManagerInterface $entityManager, JourDeLaSemaineRepository $jourRepository, ActionsRepository $actionsRepository, VigilanceRepository $vigilanceRepository, ElementSecuriteRepository $elementSecuriteRepository): Response
    {
        $zonesClient = $intervention->getZonesClient();
        $contrat     = $intervention->getContrat();

        $form = $this->createForm(InterventionType::class, $intervention, [
            'em'              => $entityManager,
            'zones_client_id' => $zonesClient ? $zonesClient->getId() : null,
            'contrat_id'      => $contrat ? $contrat->getId() : null,
        ]);
        $form->handleRequest($request);

        // Date de la fiche préremplie avec la date du jour (modifiable avant d'enregistrer)
        if (!$form->isSubmitted()) {
            $form->get('dateCreation')->setData(new \DateTime('today'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $intervention->setDateModificaion(new \DateTime());
            $intervention->setNumVersion(($intervention->getNumVersion() ?? 1) + 1);
            $this->appliquerRedacteur($intervention);
            // La fiche est revue : on efface la mention des éléments supprimés par l'admin
            $intervention->viderElementsSupprimes();
            // … et les alertes laissées par un remplacement de produit (voyant orange / rouge)
            $intervention->viderAlertesRemplacement();

            // Éléments de sécurité traités après le flush, via persistElementSecuriteData

            // Supprimer les anciennes plages
            foreach ($intervention->getPlages()->toArray() as $oldPlage) {
                $entityManager->remove($oldPlage);
            }

            // Les anciens SuppInter sont remplacés dans persistSuppInterData,
            // seulement si le formulaire a bien envoyé les supports.

            // Recréer les plages depuis le formulaire
            $plageData = $request->request->all('plage') ?? [];
            foreach ($plageData as $jourId => $periods) {
                $jour = $jourRepository->find($jourId);
                if (!$jour) continue;
                foreach (['matin', 'apmidi'] as $period) {
                    $debut = $periods[$period]['debut'] ?? '';
                    $fin   = $periods[$period]['fin']   ?? '';
                    if ($debut !== '' && $fin !== '') {
                        $plage = new Plage();
                        $plage->setHeureDebut(new \DateTime($debut));
                        $plage->setHeureFin(new \DateTime($fin));
                        $plage->setIntervention($intervention);
                        $plage->setJourDeLaSemaine($jour);
                        $entityManager->persist($plage);
                    }
                }
            }

            $entityManager->flush();

            // Recréer les supports et actions
            $this->persistSuppInterData($request, $intervention, $entityManager);

            // Supprimer les anciennes vigilances
            foreach ($intervention->getVigilanceInterventions()->toArray() as $oldVi) {
                $entityManager->remove($oldVi);
            }
            $entityManager->flush();

            // Recréer les vigilances
            $this->persistVigilanceData($request, $intervention, $entityManager);

            // Traitement des éléments de sécurité
            $this->persistElementSecuriteData($request, $intervention, $entityManager);

            $contrat = $intervention->getContrat();
            if ($contrat) {
                return $this->redirectToRoute('app_contrat_show', ['id' => $contrat->getId()], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('app_intervention_index', [], Response::HTTP_SEE_OTHER);
        }

        $jours = $jourRepository->findBy([], ['id' => 'ASC']);

        // Construire la map des plages existantes : [jourId][matin|apmidi] => Plage
        $plagesMap = [];
        foreach ($intervention->getPlages() as $plage) {
            $jourId = $plage->getJourDeLaSemaine()->getId();
            $period = ((int)$plage->getHeureDebut()->format('H') < 12) ? 'matin' : 'apmidi';
            $plagesMap[$jourId][$period] = $plage;
        }

        // Construire vigilanceDataJson depuis les VigilanceIntervention existantes
        $vigilanceData = [];
        foreach ($intervention->getVigilanceInterventions() as $vi) {
            $vig = $vi->getVigilance();
            $vigilanceData[] = [
                'id'         => $vig->getId(),
                'definition' => $vig->getDefinition(),
                'picto'      => $vig->getPicto(),
                'detail'     => $vi->getDetail(),
            ];
        }

        // Construire elementSecuriteJson avec les vrais noms depuis necessaire
        $esNomMap = $elementSecuriteRepository->findNomMap();
        $elementSecuriteData = [];
        foreach ($intervention->getElementSecurites() as $el) {
            $elementSecuriteData[] = [
                'id'    => $el->getId(),
                'nom'   => $esNomMap[$el->getNom()] ?? $el->getNom(),
                'picto' => $el->getPicto() ?? ($el->getId() . '.png'),
            ];
        }

        return $this->render('intervention/edit.html.twig', [
            'intervention'         => $intervention,
            'form'                 => $form,
            'jours'                => $jours,
            'plagesMap'            => $plagesMap,
            'actionsJson'          => $this->buildActionsJson($actionsRepository),
            'suppInterJson'        => $this->buildSuppInterJson($intervention),
            'initialZoneId'        => $zonesClient ? $zonesClient->getId() : null,
            'vigilances'           => $vigilanceRepository->findAllActif(),
            'vigilanceDataJson'    => json_encode($vigilanceData),
            'elementSecurites'    => $elementSecuriteRepository->findAllActif(),
            'esNomMap'            => $esNomMap,
            'elementSecuriteJson' => json_encode($elementSecuriteData),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_intervention_delete', methods: ['POST'])]
    public function delete(Request $request, Intervention $intervention, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$intervention->getId(), $request->getPayload()->getString('_token'))) {
            $zone = $intervention->getZonesClient();
            $libelle = $zone ? sprintf('%s – %s', $zone->getSitesClient()?->getClient()?->getNom(), $zone->getNom()) : ('n°' . $intervention->getId());
            $entityManager->remove($intervention);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Fiche d\'intervention « %s » supprimée.', $libelle));
        }

        return $this->redirectToRoute('app_dashboard', [], Response::HTTP_SEE_OTHER);
    }

    private function buildActionsJson(ActionsRepository $actionsRepository): string
    {
        $actions = $actionsRepository->findAllActif();
        $data = array_map(fn(Actions $action) => $this->serializeAction($action), $actions);

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function serializeAction(Actions $action): array
    {
        $tache = null;
        $necessaires = [];

        foreach ($action->getNecessaire() as $nec) {
            $typeId  = $nec->getTypeNecessaire()?->getId();
            $typeNom = strtolower((string) $nec->getTypeNecessaire()?->getNom());
            if ($typeId === 4) {
                $tache = ['nom' => $nec->getNom(), 'code' => $nec->getCode()];
            } else {
                $necessaires[] = ['code' => $nec->getCode(), 'nom' => $nec->getNom(), 'type_nom' => $typeNom, 'type_id' => $typeId];
            }
        }

        $meo = null;
        if ($mp = $action->getMeoProduit()) {
            // Libellé du contenant de mise en œuvre, ex. « sceau 8 L »
            $contenant = $mp->getContenant();
            $contenantNom = null;
            if ($contenant) {
                $contenantNom = trim((string) $contenant->getNom());
                if ($contenant->getVolumeEau() !== null) {
                    $contenantNom .= ' ' . $contenant->getVolumeEau() . ' ' . $contenant->getUniteVolume()?->getNom();
                }
                $contenantNom = trim($contenantNom);
            }
            $meo = [
                'produit_code'      => $mp->getProduit()?->getCode(),
                'produit_nom'       => $mp->getProduit()?->getNom(),
                'produit_couleur'   => $mp->getProduit()?->getCouleur(),
                'contenant_id'      => $mp->getContenant()?->getId(),
                'contenant_nom'     => $contenantNom,
                'volume_eau'        => $mp->getContenant()?->getVolumeEau(),
                'moyen_dosage_id'   => $mp->getMoyenDosage()?->getId(),
                'moyen_dosage_code' => $mp->getMoyenDosage()?->getCode(),
                'volume_produit'    => $mp->getVolumeProduit(),
                'temps_contact_id'  => $mp->getTempsContact()?->getId(),
            ];
        }

        return [
            'id'          => $action->getId(),
            'label'       => $tache ? $tache['nom'] : ('Action #' . $action->getId()),
            'tache'       => $tache,
            'necessaires' => $necessaires,
            'meo'         => $meo,
        ];
    }

    private function buildSuppInterJson(Intervention $intervention): string
    {
        $supports = [];
        $actionsMap = [];

        foreach ($intervention->getSuppInters() as $suppInter) {
            $pos = $suppInter->getOrdre();
            $supports[] = [
                'support_client_id' => $suppInter->getSupportClient()->getId(),
                'order_position'    => $pos,
                'nom'               => $suppInter->getSupportClient()->getTypeSupport()->getNom(),
            ];

            // Passer par SuppInterActions pour récupérer aussi l'ordre et
            // l'« autre fréquence » : sans eux, un nouvel enregistrement les effaçait.
            foreach ($suppInter->getSuppInterActions() as $sia) {
                $action = $sia->getAction();
                if (!$action) {
                    continue;
                }
                $aId = $action->getId();
                if (!isset($actionsMap[$aId])) {
                    $serialized = $this->serializeAction($action);
                    $actionsMap[$aId] = array_merge($serialized, [
                        'actionsId'          => $aId,
                        'suppInterPositions' => [],
                        'orderPosition'      => $sia->getOrdre(),
                        'frequence'          => $sia->getFrequence(),
                    ]);
                } elseif (!$actionsMap[$aId]['frequence'] && $sia->getFrequence()) {
                    $actionsMap[$aId]['frequence'] = $sia->getFrequence();
                }
                $actionsMap[$aId]['suppInterPositions'][] = $pos;
            }
        }

        // Les actions dans l'ordre enregistré (les ordres absents en dernier)
        uasort($actionsMap, fn($a, $b) => ($a['orderPosition'] ?? PHP_INT_MAX) <=> ($b['orderPosition'] ?? PHP_INT_MAX));

        // Sort supports by position
        usort($supports, fn($a, $b) => $a['order_position'] <=> $b['order_position']);

        return json_encode([
            'supports' => $supports,
            'actions'  => array_values($actionsMap),
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Le rédacteur d'une fiche est toujours le dernier créateur de fiches
     * qui l'a enregistrée (son rédacteur relié dans « Créateurs de fiches »).
     */
    private function appliquerRedacteur(Intervention $intervention): void
    {
        $user = $this->getUser();
        $redacteur = $user instanceof User ? $user->getRedacteur() : null;

        if ($redacteur && !$redacteur->isActif()) {
            $this->addFlash('warning', sprintf("Votre rédacteur « %s » est désactivé : le rédacteur de la fiche n'a pas été mis à jour. Demandez à l'administrateur de le réactiver.", $redacteur->getInitial()));
        } elseif ($redacteur) {
            $intervention->setRedacteur($redacteur);
        } else {
            $this->addFlash('warning', "Aucun rédacteur n'est relié à votre compte : le rédacteur de la fiche n'a pas été mis à jour. Demandez à l'administrateur de vous en attribuer un.");
        }
    }

    private function persistSuppInterData(Request $request, Intervention $intervention, EntityManagerInterface $em): void
    {
        $raw = $request->request->get('supp_inter_data', '');
        if (empty($raw)) {
            return;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['supports'])) {
            return;
        }

        // Remplacer les anciens SuppInter (uniquement maintenant que les données sont valides :
        // si le JavaScript n'a rien envoyé, la fiche garde ses supports).
        foreach ($intervention->getSuppInters()->toArray() as $oldSuppInter) {
            $intervention->removeSuppInter($oldSuppInter);
            $em->remove($oldSuppInter);
        }
        $em->flush();

        // Map position → SuppInter entity
        // Les supports archivés ou d'une autre zone et les actions désactivées
        // sont retirés à l'enregistrement : la fiche redevient cohérente (voyant vert).
        $zone = $intervention->getZonesClient();
        $retires = [];
        $suppInterMap = [];
        foreach ($data['supports'] as $suppData) {
            $support = $em->find(SupportClient::class, (int)$suppData['support_client_id']);
            if (!$support) {
                continue;
            }
            $horsZone = $zone && $support->getZonesClient() && $support->getZonesClient()->getId() !== $zone->getId();
            if (!$support->isActif() || $horsZone) {
                $retires[] = sprintf('support « %s »', $support->getTypeSupport()?->getNom());
                continue;
            }
            $suppInter = new SuppInter();
            $suppInter->setIntervention($intervention);
            $suppInter->setSupportClient($support);
            $suppInter->setOrdre((int)$suppData['order_position']);
            $em->persist($suppInter);
            $suppInterMap[(int)$suppData['order_position']] = $suppInter;
        }
        $em->flush();

        // Lier les actions aux SuppInter avec leur ordre et fréquence
        foreach ($data['actions'] ?? [] as $actionData) {
            $action = $em->find(Actions::class, (int)$actionData['actions_id']);
            if (!$action) {
                continue;
            }
            if ($action->isActif() === false) {
                $retires[] = sprintf('action « %s »', $action->getLabel());
                continue;
            }
            $ordre = (int)($actionData['ordre'] ?? 0);
            $frequence = !empty($actionData['frequence']) ? $actionData['frequence'] : null;
            foreach ($actionData['supp_inter_positions'] as $position) {
                if (isset($suppInterMap[(int)$position])) {
                    $suppInterMap[(int)$position]->addAction($action, $ordre, $frequence);
                }
            }
        }
        $em->flush();

        if ($retires) {
            $this->addFlash('info', 'Fiche remise en cohérence : ' . implode(', ', array_unique($retires)) . ' retiré(s) de la fiche (plus présent(s) dans la zone ou désactivé(s)).');
        }
    }

    private function persistElementSecuriteData(Request $request, Intervention $intervention, EntityManagerInterface $em): void
    {
        $raw = $request->request->get('element_securite_data', '');
        if (empty($raw)) return;
        $data = json_decode($raw, true);
        if (!is_array($data)) return;

        $submittedIds = array_map('intval', array_column($data, 'id'));

        // Retirer les éléments désélectionnés ou désactivés (côté propriétaire)
        foreach ($intervention->getElementSecurites()->toArray() as $el) {
            if (!in_array($el->getId(), $submittedIds, true) || !$el->isActif()) {
                $el->removeIntervention($intervention);
            }
        }

        // Ajouter les nouveaux éléments
        $currentIds = array_map(fn($el) => $el->getId(), $intervention->getElementSecurites()->toArray());
        foreach ($submittedIds as $id) {
            if (!in_array($id, $currentIds, true)) {
                $el = $em->getRepository(ElementSecurite::class)->find($id);
                // Élément supprimé ou désactivé : non ajouté (le voyant repasse au vert)
                if ($el && $el->isActif()) {
                    $el->addIntervention($intervention);
                }
            }
        }

        $em->flush();
    }

    private function persistVigilanceData(Request $request, Intervention $intervention, EntityManagerInterface $em): void
    {
        $raw = $request->request->get('vigilance_data', '');
        if (empty($raw)) return;

        $data = json_decode($raw, true);
        if (!is_array($data)) return;

        foreach ($data as $item) {
            $vigilance = $em->getRepository(Vigilance::class)->find((int) ($item['id'] ?? 0));
            // Vigilance supprimée ou désactivée : retirée de la fiche (le voyant repasse au vert)
            if (!$vigilance || !$vigilance->isActif()) {
                continue;
            }
            $vi = new VigilanceIntervention();
            $vi->setVigilance($vigilance);
            $vi->setIntervention($intervention);
            $vi->setDetail(!empty($item['detail']) ? $item['detail'] : null);
            $em->persist($vi);
        }
        $em->flush();
    }
}
