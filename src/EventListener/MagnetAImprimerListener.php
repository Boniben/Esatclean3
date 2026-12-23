<?php

namespace App\EventListener;

use App\Entity\Client;
use App\Entity\Magnet;
use App\Entity\MagnetAImprimer;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\RemplacementProduit;
use App\Entity\SitesClient;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Entity\Temperature;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Remplit la liste « Nouveaux magnets à imprimer » : une donnée qui a des magnets est
 * signalée quand elle est ajoutée, réactivée, issue d'un remplacement de produit, ou
 * à chaque enregistrement d'une modification (choix de Benjamin : toute modification,
 * même d'un champ non imprimé). Elle est retirée de la liste si elle est désactivée ou
 * supprimée.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class MagnetAImprimerListener
{
    /** Champs qui ne comptent pas comme une modification (désactivation gérée à part). */
    private const IGNORES = ['actif', 'dateDesactivation', 'remplacePar'];

    /** Champs du produit repris sur les magnets de ses MEO. */
    private const CHAMPS_PRODUIT_SUR_MEO = ['nom', 'code', 'couleur', 'photo', 'tempsContact'];

    /** Champs du produit repris sur les magnets de ses sous-produits. */
    private const CHAMPS_PRODUIT_SUR_SOUS = ['nom', 'code', 'couleur', 'photo', 'ph', 'tempsContact', 'surfaceApplication'];

    /** Champs du consommable repris sur les magnets de ses sous-consommables. */
    private const CHAMPS_CONSOMMABLE_SUR_SOUS = ['nom', 'code'];

    /** Plus le rang est haut, plus le motif l'emporte sur une ligne déjà présente. */
    private const RANG = [
        MagnetAImprimer::MODIFICATION => 1,
        MagnetAImprimer::REACTIVATION => 2,
        MagnetAImprimer::AJOUT => 3,
        MagnetAImprimer::REMPLACEMENT => 4,
    ];

    /** @var array<int, array{0: object, 1: string}> objet => motif, résolu après le flush (ids des ajouts) */
    private array $aSignaler = [];
    /** @var list<array{0: string, 1: int}> */
    private array $aRetirer = [];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $e) {
            if ($e instanceof SitesClient) {
                $this->signaler($e->getClient(), MagnetAImprimer::MODIFICATION);
            } elseif ($e instanceof RemplacementProduit) {
                $this->signalerRemplacement($e->getNouveauProduit());
            } elseif (self::cible($e) && $e->isActif() !== false) {
                $this->signaler($e, MagnetAImprimer::AJOUT);
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $e) {
            $cs = $uow->getEntityChangeSet($e);
            if ($e instanceof RemplacementProduit) {
                if (isset($cs['nouveauProduit'])) {
                    $this->signalerRemplacement($e->getNouveauProduit());
                }
                continue;
            }
            if ($e instanceof SitesClient) {
                if (isset($cs['nom']) || isset($cs['actif']) || isset($cs['client'])) {
                    $this->signaler($e->getClient(), MagnetAImprimer::MODIFICATION);
                    if (isset($cs['client'])) {
                        $this->signaler($cs['client'][0], MagnetAImprimer::MODIFICATION);
                    }
                }
                continue;
            }
            $cible = self::cible($e);
            if (!$cible) {
                continue;
            }
            if (isset($cs['actif'])) {
                if ($cs['actif'][1] === false) {
                    $this->retirer($e);
                    continue;
                }
                if ($cs['actif'][1] === true) {
                    $this->signaler($e, MagnetAImprimer::REACTIVATION);
                }
            }
            if ($e->isActif() === false) {
                continue;
            }
            $changes = array_diff(array_keys($cs), self::IGNORES);
            if ($changes) {
                $this->signaler($e, MagnetAImprimer::MODIFICATION);
            }
            if ($e instanceof Necessaire && array_intersect($changes, self::CHAMPS_CONSOMMABLE_SUR_SOUS)) {
                foreach ($e->getSousConsommablesActifs() as $sous) {
                    $this->signaler($sous, MagnetAImprimer::MODIFICATION);
                }
            }
            if ($e instanceof Produit && array_intersect($changes, self::CHAMPS_PRODUIT_SUR_SOUS)) {
                foreach ($e->getSousProduitsActifs() as $sous) {
                    $this->signaler($sous, MagnetAImprimer::MODIFICATION);
                }
            }
            if ($e instanceof Produit && array_intersect($changes, self::CHAMPS_PRODUIT_SUR_MEO)) {
                foreach ($e->getMeoProduits() as $meo) {
                    if ($meo->isActif() !== false) {
                        $this->signaler($meo, MagnetAImprimer::MODIFICATION);
                    }
                }
            }
        }

        // Relations plusieurs-à-plusieurs (fournisseurs, températures, actions chimiques d'un produit…).
        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $proprio = $collection->getOwner();
            if (self::cible($proprio) && $proprio->isActif() !== false && !$uow->isScheduledForInsert($proprio)) {
                $this->signaler($proprio, MagnetAImprimer::MODIFICATION);
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $e) {
            if (self::cible($e)) {
                $this->retirer($e);
            } elseif ($e instanceof SitesClient) {
                $this->signaler($e->getClient(), MagnetAImprimer::MODIFICATION);
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$this->aSignaler && !$this->aRetirer) {
            return;
        }
        $aSignaler = $this->aSignaler;
        $aRetirer = $this->aRetirer;
        $this->aSignaler = $this->aRetirer = [];

        $cnx = $args->getObjectManager()->getConnection();
        foreach ($aRetirer as [$cible, $id]) {
            $cnx->executeStatement('DELETE FROM magnet_a_imprimer WHERE cible = ? AND element_id = ?', [$cible, $id]);
        }
        $maintenant = (new \DateTime())->format('Y-m-d H:i:s');
        foreach ($aSignaler as [$objet, $motif]) {
            $id = $objet->getId();
            if (!$id || $objet->isActif() === false) {
                continue;
            }
            $cible = self::cible($objet);
            $actuel = $cnx->fetchOne('SELECT motif FROM magnet_a_imprimer WHERE cible = ? AND element_id = ?', [$cible, $id]);
            if ($actuel === false) {
                $cnx->insert('magnet_a_imprimer', ['cible' => $cible, 'element_id' => $id, 'motif' => $motif, 'date_signalement' => $maintenant]);
            } else {
                $garde = (self::RANG[$actuel] ?? 0) >= self::RANG[$motif] ? $actuel : $motif;
                $cnx->update('magnet_a_imprimer', ['motif' => $garde, 'date_signalement' => $maintenant], ['cible' => $cible, 'element_id' => $id]);
            }
        }
    }

    /** Cible de magnet de cet objet, ou null si ce n'est pas une donnée qui a des magnets. */
    public static function cible(?object $e): ?string
    {
        return match (true) {
            $e instanceof Produit => Magnet::CIBLE_PRODUIT,
            $e instanceof Necessaire => Magnet::CIBLE_NECESSAIRE,
            $e instanceof SousConsommable => MagnetAImprimer::CIBLE_SOUS_CONSOMMABLE,
            $e instanceof SousProduit => MagnetAImprimer::CIBLE_SOUS_PRODUIT,
            $e instanceof Client => Magnet::CIBLE_CLIENT,
            $e instanceof MeoProduit => Magnet::CIBLE_MEO,
            $e instanceof Temperature => Magnet::CIBLE_TEMPERATURE,
            default => null,
        };
    }

    private function signalerRemplacement(?Produit $produit): void
    {
        if (!$produit) {
            return;
        }
        $this->signaler($produit, MagnetAImprimer::REMPLACEMENT);
        foreach ($produit->getMeoProduits() as $meo) {
            $this->signaler($meo, MagnetAImprimer::REMPLACEMENT);
        }
    }

    private function signaler(?object $objet, string $motif): void
    {
        if (!$objet || !self::cible($objet)) {
            return;
        }
        $cle = spl_object_id($objet);
        if (isset($this->aSignaler[$cle]) && self::RANG[$this->aSignaler[$cle][1]] >= self::RANG[$motif]) {
            return;
        }
        $this->aSignaler[$cle] = [$objet, $motif];
    }

    private function retirer(object $objet): void
    {
        unset($this->aSignaler[spl_object_id($objet)]);
        if ($objet->getId()) {
            $this->aRetirer[] = [self::cible($objet), $objet->getId()];
        }
    }
}
