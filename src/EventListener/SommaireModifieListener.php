<?php

namespace App\EventListener;

use App\Entity\Client;
use App\Entity\Contrat;
use App\Entity\Intervention;
use App\Entity\SitesClient;
use App\Entity\ZonesClient;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Passe le sommaire d'un contrat « à réimprimer » (voyant rouge) quand une donnée qu'il
 * imprime change : fiche ajoutée/supprimée, complément, détail ou ordre d'une fiche,
 * nom ou type d'une zone, nom du site, nom ou photo du client.
 * (Les rubriques fixes A, B, C… sont signalées par l'admin du sommaire.)
 */
#[AsDoctrineListener(event: Events::onFlush)]
class SommaireModifieListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em  = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $aSignaler = [];   // id contrat => [Contrat, raisons[]]

        $signaler = function (?Contrat $contrat, string $raison) use (&$aSignaler, $uow) {
            if (!$contrat || !$contrat->isActif() || $uow->isScheduledForDelete($contrat)) {
                return;
            }
            $cle = spl_object_id($contrat);
            $aSignaler[$cle] ??= [$contrat, []];
            $aSignaler[$cle][1][] = $raison;
        };
        $contratsDeZone = function (ZonesClient $zone): array {
            $c = [];
            foreach ($zone->getInterventions() as $i) {
                if ($i->getContrat()) {
                    $c[spl_object_id($i->getContrat())] = $i->getContrat();
                }
            }

            return $c;
        };
        $nomZone = fn (Intervention $i) => $i->getZonesClient()?->getNom() ?? '?';

        foreach ($uow->getScheduledEntityInsertions() as $e) {
            if ($e instanceof Intervention) {
                $signaler($e->getContrat(), 'Fiche ajoutée : '.$nomZone($e));
            }
        }
        foreach ($uow->getScheduledEntityDeletions() as $e) {
            if ($e instanceof Intervention) {
                $signaler($e->getContrat(), 'Fiche supprimée : '.$nomZone($e));
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $e) {
            $cs = $uow->getEntityChangeSet($e);
            if ($e instanceof Intervention) {
                if (isset($cs['contrat'])) {
                    [$avant, $apres] = $cs['contrat'];
                    $signaler($avant, 'Fiche retirée : '.$nomZone($e));
                    $signaler($apres, 'Fiche ajoutée : '.$nomZone($e));
                }
                if (isset($cs['zonesClient'])) {
                    $signaler($e->getContrat(), 'Zone de fiche changée : '.$nomZone($e));
                }
                if (isset($cs['sommaireComplement']) || isset($cs['sommaireDetail'])) {
                    $signaler($e->getContrat(), 'Détail modifié : '.$nomZone($e));
                }
                if (isset($cs['sommaireOrdre'])) {
                    $signaler($e->getContrat(), 'Ordre des zones modifié');
                }
            } elseif ($e instanceof ZonesClient && (isset($cs['nom']) || isset($cs['typeZone']))) {
                foreach ($contratsDeZone($e) as $c) {
                    $signaler($c, isset($cs['nom']) ? 'Zone renommée : '.$e->getNom() : 'Type de zone changé : '.$e->getNom());
                }
            } elseif ($e instanceof SitesClient && isset($cs['nom'])) {
                foreach ($e->getContrats() as $c) {
                    $signaler($c, 'Nom du site modifié');
                }
            } elseif ($e instanceof Client && (isset($cs['picto']) || isset($cs['nom']))) {
                foreach ($e->getSitesClients() as $site) {
                    foreach ($site->getContrats() as $c) {
                        $signaler($c, isset($cs['picto']) ? 'Photo du client modifiée' : 'Nom du client modifié');
                    }
                }
            }
        }

        $meta = $em->getClassMetadata(Contrat::class);
        foreach ($aSignaler as [$contrat, $raisons]) {
            foreach (array_unique($raisons) as $raison) {
                $contrat->signalerSommaireModifie($raison);
            }
            if (!$uow->isScheduledForInsert($contrat)) {
                $uow->recomputeSingleEntityChangeSet($meta, $contrat);
            }
        }
    }
}
