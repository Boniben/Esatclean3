<?php

namespace App\Service;

use App\Entity\Actions;
use App\Entity\Client;
use App\Entity\Contenant;
use App\Entity\Contrat;
use App\Entity\ElementSecurite;
use App\Entity\Intervention;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SitesClient;
use App\Entity\TempsContact;
use App\Entity\Vigilance;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Suppression définitive d'une donnée de référence désactivée, avec la même cascade
 * que la désactivation :
 *   produit / contenant / moyen de dosage / temps de contact → leurs mises en œuvre → leurs actions
 *   mise en œuvre → ses actions
 *   nécessaire → les actions qui l'utilisent
 *   action, vigilance, élément de sécurité → retirés des fiches d'intervention
 *
 * Chaque fiche touchée garde un message derrière son voyant rouge
 * (Intervention::ajouterElementSupprime) jusqu'à sa prochaine mise à jour.
 */
class SuppressionReferentiel
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Vrai si l'élément peut être supprimé même s'il est utilisé (cascade gérée ici). */
    public function gereCascade(object $element): bool
    {
        return $element instanceof Actions || $element instanceof MeoProduit || $element instanceof Necessaire
            || $element instanceof Produit || $element instanceof Contenant || $element instanceof MoyenDosage || $element instanceof TempsContact
            || $element instanceof ElementSecurite
            || $element instanceof Vigilance || $element instanceof Contrat || $element instanceof Client || $element instanceof SitesClient;
    }

    /**
     * Ce que la suppression emportera, pour le message de confirmation.
     *
     * @return array{meo: int, actions: int, fiches: int}
     */
    public function bilan(object $element): array
    {
        $meos    = $this->meosDe($element);
        $actions = $this->actionsDe($element);
        $fiches  = [];
        foreach ($actions as $a) {
            foreach ($a->getSuppInterActions() as $sia) {
                $f = $sia->getSuppInter()?->getIntervention();
                if ($f) {
                    $fiches[$f->getId()] = true;
                }
            }
        }
        if ($element instanceof Vigilance) {
            foreach ($element->getVigilanceInterventions() as $vi) {
                if ($vi->getIntervention()) {
                    $fiches[$vi->getIntervention()->getId()] = true;
                }
            }
        }

        if ($element instanceof ElementSecurite) {
            foreach ($element->getIntervention() as $f) {
                $fiches[$f->getId()] = true;
            }
        }

        return [
            'meo'     => $element instanceof MeoProduit ? 0 : count($meos),
            'actions' => $element instanceof Actions ? 0 : count($actions),
            'fiches'  => count($fiches),
        ];
    }

    /**
     * Retire l'élément des données qui l'utilisent et supprime ses dépendants
     * (sans supprimer l'élément lui-même ni flusher). Retourne le nombre de fiches touchées.
     */
    public function detacher(object $element, string $nomElement): int
    {
        $date    = (new \DateTime())->format('d/m/Y');
        $origine = $this->libelleOrigine($element, $nomElement);
        $fiches  = [];

        if ($element instanceof Vigilance) {
            $message = sprintf(
                'La vigilance « %s »%s a été supprimée le %s : elle a été retirée de la fiche.',
                $element->getDefinition(),
                $element->getDateDesactivation() ? ' (désactivée le '.$element->getDateDesactivation()->format('d/m/Y').')' : '',
                $date
            );
            foreach ($element->getVigilanceInterventions()->toArray() as $vi) {
                $this->marquer($vi->getIntervention(), $message, $fiches);
                $element->removeVigilanceIntervention($vi);
                $this->em->remove($vi);
            }

            return count($fiches);
        }

        if ($element instanceof ElementSecurite) {
            $message = sprintf(
                'L\'élément de sécurité « %s »%s a été supprimé le %s : il a été retiré de la fiche.',
                $element->getNom(),
                $element->getDateDesactivation() ? ' (désactivé le '.$element->getDateDesactivation()->format('d/m/Y').')' : '',
                $date
            );
            foreach ($element->getIntervention()->toArray() as $f) {
                $this->marquer($f, $message, $fiches);
                $element->removeIntervention($f);
            }

            return count($fiches);
        }

        foreach ($this->actionsDe($element) as $action) {
            $message = sprintf(
                'L\'action « %s » a été supprimée le %s%s : elle a été retirée de la fiche.',
                $action->getLabel(), $date, $origine
            );
            foreach ($action->getSuppInterActions()->toArray() as $sia) {
                $this->marquer($sia->getSuppInter()?->getIntervention(), $message, $fiches);
                $sia->getSuppInter()?->removeSuppInterAction($sia);
                $action->getSuppInterActions()->removeElement($sia);
                $this->em->remove($sia);
            }
            if ($action !== $element) {
                foreach ($action->getNecessaire()->toArray() as $nec) {
                    $action->removeNecessaire($nec);
                }
                $this->em->remove($action);
            }
        }

        if (!$element instanceof MeoProduit) {
            foreach ($this->meosDe($element) as $meo) {
                $this->em->remove($meo);
            }
        }

        return count($fiches);
    }

    /** @return MeoProduit[] */
    private function meosDe(object $element): array
    {
        return match (true) {
            $element instanceof MeoProduit => [$element],
            $element instanceof Produit, $element instanceof Contenant, $element instanceof MoyenDosage, $element instanceof TempsContact
                => $element->getMeoProduits()->toArray(),
            default => [],
        };
    }

    /** @return Actions[] */
    private function actionsDe(object $element): array
    {
        if ($element instanceof Actions) {
            return [$element];
        }
        if ($element instanceof Necessaire) {
            return $element->getActions()->toArray();
        }
        $actions = [];
        foreach ($this->meosDe($element) as $meo) {
            foreach ($meo->getActions() as $a) {
                $actions[spl_object_id($a)] = $a;
            }
        }

        return array_values($actions);
    }

    private function libelleOrigine(object $element, string $nom): string
    {
        $type = match (true) {
            $element instanceof MeoProduit  => 'de la mise en œuvre',
            $element instanceof Produit     => 'du produit',
            $element instanceof Contenant   => 'du contenant',
            $element instanceof MoyenDosage => 'du moyen de dosage',
            $element instanceof Necessaire  => 'du nécessaire',
            $element instanceof TempsContact => 'du temps de contact',
            default                          => null,
        };

        return $type ? sprintf(' (suite à la suppression %s « %s »)', $type, $nom) : '';
    }

    /** @param array<int, true> $fiches */
    private function marquer(?Intervention $fiche, string $message, array &$fiches): void
    {
        if (!$fiche) {
            return;
        }
        if (!in_array($message, $fiche->getElementsSupprimes(), true)) {
            $fiche->ajouterElementSupprime($message);
        }
        $fiches[$fiche->getId()] = true;
    }
}
