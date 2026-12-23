<?php

namespace App\EventListener;

use App\Entity\LexiqueAImprimer as L;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\Declinaison;
use App\Service\Lexique;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Allume les voyants « à imprimer » du lexique (produits et nécessaires) :
 * - fiche d'un élément : ajout, réactivation ou toute modification (retirée s'il est
 *   désactivé ou supprimé : les fiches ne concernent que les actifs) ;
 * - sommaire (actifs) et historique des codes (actifs + désactivés) de sa famille :
 *   ajout, désactivation, réactivation, suppression, changement de nom, de code ou de type.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class LexiqueAImprimerListener
{
    /**
     * Champs qui ne comptent pas comme une modification de la fiche : désactivation (gérée à part)
     * et conditionnement, qui n'est imprimé que sur les demandes de devis.
     */
    private const IGNORES = ['actif', 'dateDesactivation', 'remplacePar', 'contenance', 'contenanceUnite', 'emballage', 'quantiteColis'];

    /**
     * Champs repris dans le sommaire (ou qui le découpent en parties) et l'historique des codes.
     * Le changement d'un autre champ n'éteint/allume que la fiche.
     */
    private const CHAMPS_SOMMAIRE = ['nom', 'code', 'type_necessaire', 'actionChimique', 'mecanise', 'surfaceApplication', 'referenceClient', 'fournisseur', 'photo', 'picto'];

    private const RANG = [
        L::MODIFICATION => 1,
        L::DESACTIVATION => 2,
        L::SUPPRESSION => 2,
        L::REACTIVATION => 3,
        L::AJOUT => 4,
    ];

    /** @var array<string, array{0: string, 1: string, 2: object|int, 3: string}> clé => [famille, document, objet ou 0, motif] */
    private array $aSignaler = [];
    /** @var list<array{0: string, 1: int, 2: string}> fiches à retirer : [famille, id, document] */
    private array $aRetirer = [];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $e) {
            if (($f = Lexique::familleDe($e)) && $e->isActif() !== false) {
                $this->fiche($f, $e, L::AJOUT);
                $this->sommaires($f, L::AJOUT);
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $e) {
            if (!($f = Lexique::familleDe($e))) {
                continue;
            }
            $cs = $uow->getEntityChangeSet($e);

            if (isset($cs['type_necessaire'])) {
                $ancien = $cs['type_necessaire'][0]?->getId();
                if ($ancien) {
                    $this->aRetirer[] = [(string) $ancien, (int) $e->getId(), L::FICHE];
                    $this->sommaires((string) $ancien, L::MODIFICATION);
                }
            }
            if (isset($cs['actif'])) {
                if ($cs['actif'][1] === false) {
                    $this->retirerFiche($f, $e);
                    foreach ($e instanceof Declinaison ? [] : $e->getDeclinaisons() as $sous) {
                        $this->retirerFiche($f, $sous);
                    }
                    $this->sommaires($f, L::DESACTIVATION);
                    continue;
                }
                if ($cs['actif'][1] === true) {
                    $this->fiche($f, $e, L::REACTIVATION);
                    foreach ($e instanceof Declinaison ? [] : $e->getDeclinaisonsActives() as $sous) {
                        $this->fiche($f, $sous, L::REACTIVATION);
                    }
                    $this->sommaires($f, L::REACTIVATION);
                }
            }
            $changes = array_diff(array_keys($cs), self::IGNORES);
            if (array_intersect($changes, self::CHAMPS_SOMMAIRE)) {
                // L'historique liste aussi les désactivés : un code renommé y change toujours.
                if (array_intersect($changes, ['nom', 'code', 'type_necessaire'])) {
                    $this->document($f, L::HISTORIQUE, 0, L::MODIFICATION);
                }
                if ($e->isActif() !== false) {
                    $this->document($f, L::SOMMAIRE, 0, L::MODIFICATION);
                }
            }
            if ($changes && $e->isActif() !== false) {
                $this->fiche($f, $e, isset($cs['type_necessaire']) ? L::AJOUT : L::MODIFICATION);
                // Le nom, le code et le texte de l'article sont imprimés sur la fiche de ses déclinaisons.
                if (!$e instanceof Declinaison && array_intersect($changes, ['nom', 'code', 'precisions', 'precisionsUtilisation'])) {
                    foreach ($e->getDeclinaisonsActives() as $sous) {
                        $this->fiche($f, $sous, L::MODIFICATION);
                    }
                }
            }
        }

        // Relations plusieurs-à-plusieurs (fournisseurs, températures, actions chimiques d'un produit…).
        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $proprio = $collection->getOwner();
            $f = Lexique::familleDe($proprio);
            if ($f && $proprio->isActif() !== false && !$uow->isScheduledForInsert($proprio)) {
                $this->fiche($f, $proprio, L::MODIFICATION);
                // Les fournisseurs d'un produit sont imprimés dans le sommaire.
                if ($collection->getMapping()->fieldName === 'fournisseurs') {
                    $this->document($f, L::SOMMAIRE, 0, L::MODIFICATION);
                }
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $e) {
            if ($f = Lexique::familleDe($e)) {
                $this->retirerFiche($f, $e);
                $this->sommaires($f, L::SUPPRESSION);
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
        foreach ($aRetirer as [$famille, $id, $document]) {
            $cnx->executeStatement("DELETE FROM lexique_a_imprimer WHERE famille = ? AND document = ? AND element_id = ?", [$famille, $document, $id]);
        }
        $maintenant = (new \DateTime())->format('Y-m-d H:i:s');
        foreach ($aSignaler as [$famille, $document, $objet, $motif]) {
            $id = 0;
            if (\is_object($objet)) {
                $id = (int) $objet->getId();
                // Famille relue après le flush (un nécessaire a pu changer de type).
                $famille = Lexique::familleDe($objet) ?? $famille;
                if (!$id || $objet->isActif() === false) {
                    continue;
                }
            }
            $cle = ['famille' => $famille, 'document' => $document, 'element_id' => $id];
            $actuel = $cnx->fetchOne('SELECT motif FROM lexique_a_imprimer WHERE famille = ? AND document = ? AND element_id = ?', array_values($cle));
            if ($actuel === false) {
                $cnx->insert('lexique_a_imprimer', $cle + ['motif' => $motif, 'date_signalement' => $maintenant]);
            } else {
                $garde = (self::RANG[$actuel] ?? 0) >= self::RANG[$motif] ? $actuel : $motif;
                $cnx->update('lexique_a_imprimer', ['motif' => $garde, 'date_signalement' => $maintenant], $cle);
            }
        }
    }

    private static function documentFiche(object $objet): string
    {
        return $objet instanceof Declinaison ? L::FICHE_SOUS : L::FICHE;
    }

    private function retirerFiche(string $famille, object $objet): void
    {
        unset($this->aSignaler[$famille.'|fiche|'.spl_object_id($objet)]);
        if ($objet->getId()) {
            $this->aRetirer[] = [$famille, (int) $objet->getId(), self::documentFiche($objet)];
        }
    }

    private function fiche(string $famille, object $objet, string $motif): void
    {
        $this->ajouter($famille.'|fiche|'.spl_object_id($objet), [$famille, self::documentFiche($objet), $objet, $motif]);
    }

    private function sommaires(string $famille, string $motif): void
    {
        $this->document($famille, L::SOMMAIRE, 0, $motif);
        $this->document($famille, L::HISTORIQUE, 0, $motif);
    }

    private function document(string $famille, string $document, int $id, string $motif): void
    {
        $this->ajouter($famille.'|'.$document.'|'.$id, [$famille, $document, $id, $motif]);
    }

    private function ajouter(string $cle, array $ligne): void
    {
        if (isset($this->aSignaler[$cle]) && self::RANG[$this->aSignaler[$cle][3]] >= self::RANG[$ligne[3]]) {
            return;
        }
        $this->aSignaler[$cle] = $ligne;
    }
}
