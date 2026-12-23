<?php

namespace App\Service;

use App\Entity\Actions;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;

/**
 * Ce qu'on peut réactiver avec un produit (sous-produits, MEO, actions) ou un nécessaire
 * (sous-consommables, actions). Ce qui avait été désactivé en même temps que l'article est
 * coché d'avance ; ce qui dépend encore d'un autre élément désactivé est bloqué, avec la raison.
 *
 * @phpstan-type LigneAction array{action: Actions, coche: bool, blocage: ?string, avant: bool}
 * @phpstan-type Groupe array{meo: ?MeoProduit, inactive: bool, coche: bool, blocage: ?string, avant: bool, actions: list<LigneAction>}
 */
class ReactivationArticles
{
    /** Vrai s'il y a quelque chose à choisir ; sinon la réactivation est immédiate. */
    public function aChoisir(Produit|Necessaire $article): bool
    {
        return !$article->getDeclinaisons()->isEmpty() || $this->groupes([$article])[$article->getId()];
    }

    /**
     * MEO et actions désactivées de chaque article. Une action commune à plusieurs articles
     * du lot n'apparaît qu'une fois.
     *
     * @param list<Produit|Necessaire> $articles réactivés ensemble
     *
     * @return array<int, list<Groupe>> id de l'article => groupes
     */
    public function groupes(array $articles): array
    {
        $vues = [];
        $resultat = [];
        foreach ($articles as $article) {
            $groupes = [];
            if ($article instanceof Produit) {
                foreach ($this->parId($article->getMeoProduits()->toArray()) as $meo) {
                    $blocage = $meo->isActif() ? null : $this->blocageMeo($meo);
                    $actions = $this->lignes($article, $meo->getActions()->toArray(), $articles, $vues, $blocage);
                    if (!$meo->isActif() || $actions) {
                        $groupes[] = [
                            'meo' => $meo,
                            'inactive' => !$meo->isActif(),
                            'coche' => !$blocage && $this->enMemeTemps($article, $meo),
                            'blocage' => $blocage,
                            'avant' => !$this->memeDate($article, $meo),
                            'actions' => $actions,
                        ];
                    }
                }
            } elseif ($actions = $this->lignes($article, $article->getActions()->toArray(), $articles, $vues, null)) {
                $groupes[] = ['meo' => null, 'inactive' => false, 'coche' => false, 'blocage' => null, 'avant' => false, 'actions' => $actions];
            }
            $resultat[$article->getId()] = $groupes;
        }

        return $resultat;
    }

    /**
     * Réactive les articles et ce qui a été coché. Une action cochée réactive aussi sa MEO.
     *
     * @param list<Produit|Necessaire> $articles
     * @param int[]                    $sous
     * @param int[]                    $meos
     * @param int[]                    $actions
     *
     * @return array{sous: int, meos: int, actions: int, sansSous: list<Produit|Necessaire>}
     */
    public function appliquer(array $articles, array $sous, array $meos, array $actions): array
    {
        $bilan = ['sous' => 0, 'meos' => 0, 'actions' => 0, 'sansSous' => []];
        foreach ($this->groupes($articles) as $groupes) {
            foreach ($groupes as $g) {
                if ($g['blocage']) {
                    continue;
                }
                $meoVoulue = $g['inactive'] && in_array($g['meo']->getId(), $meos, true);
                foreach ($g['actions'] as $l) {
                    if (!$l['blocage'] && in_array($l['action']->getId(), $actions, true)) {
                        $l['action']->setActif(true)->setDateDesactivation(null);
                        ++$bilan['actions'];
                        $meoVoulue = $g['inactive'];
                    }
                }
                if ($meoVoulue) {
                    $g['meo']->setActif(true)->setDateDesactivation(null);
                    ++$bilan['meos'];
                }
            }
        }
        foreach ($articles as $article) {
            $nb = $article->choisirDeclinaisonsActives($sous);
            $bilan['sous'] += $nb;
            if (!$nb && !$article->getDeclinaisons()->isEmpty()) {
                $bilan['sansSous'][] = $article;
            }
            $article->setActif(true);
            $article->setDateDesactivation(null);
        }

        return $bilan;
    }

    /**
     * @param Actions[]                $actions
     * @param list<Produit|Necessaire> $lot
     * @param array<int, true>         $vues
     *
     * @return list<LigneAction>
     */
    private function lignes(Produit|Necessaire $article, array $actions, array $lot, array &$vues, ?string $blocageMeo): array
    {
        $lignes = [];
        foreach ($this->parId($actions) as $action) {
            if ($action->isActif() || isset($vues[$action->getId()])) {
                continue;
            }
            $vues[$action->getId()] = true;
            $blocage = $blocageMeo ?? $this->blocageAction($article, $action, $lot);
            $lignes[] = [
                'action' => $action,
                'coche' => !$blocage && $this->enMemeTemps($article, $action),
                'blocage' => $blocage,
                'avant' => !$this->memeDate($article, $action),
            ];
        }

        return $lignes;
    }

    /** @param list<Produit|Necessaire> $lot */
    private function blocageAction(Produit|Necessaire $article, Actions $action, array $lot): ?string
    {
        foreach ($action->getNecessaire() as $n) {
            if (!$n->isActif() && !in_array($n, $lot, true)) {
                return sprintf('%s %s est désactivé', $n->getCode(), $n->getNom());
            }
        }
        $meo = $action->getMeoProduit();
        // Depuis son produit, la MEO est proposée dans la même liste.
        if ($meo && !$meo->isActif() && $meo->getProduit() !== $article) {
            return sprintf('sa MEO produit (%s) est désactivée', $meo->getProduit()?->getCode() ?? 'n°'.$meo->getId());
        }

        return null;
    }

    private function blocageMeo(MeoProduit $meo): ?string
    {
        return match (true) {
            $meo->getContenant()?->isActif() === false => sprintf('son contenant « %s » est désactivé', $meo->getContenant()->getNom()),
            $meo->getMoyenDosage()?->isActif() === false => sprintf('son moyen de dosage « %s » est désactivé', $meo->getMoyenDosage()->getNom()),
            $meo->getTempsContact()?->isActif() === false => sprintf('son temps de contact « %s min » est désactivé', $meo->getTempsContact()->getTempsContact()),
            default => null,
        };
    }

    /** Coché d'avance, sauf pour un produit remplacé : les fiches utilisent déjà les MEO et actions du nouveau. */
    private function enMemeTemps(Produit|Necessaire $article, MeoProduit|Actions $element): bool
    {
        return $this->memeDate($article, $element) && !($article instanceof Produit && $article->getRemplacePar());
    }

    private function memeDate(Produit|Necessaire $article, MeoProduit|Actions $element): bool
    {
        $date = $article->getDateDesactivation()?->format('Y-m-d H:i:s');

        return $date !== null && $element->getDateDesactivation()?->format('Y-m-d H:i:s') === $date;
    }

    /** @template T of MeoProduit|Actions @param T[] $elements @return T[] */
    private function parId(array $elements): array
    {
        usort($elements, fn ($a, $b) => $a->getId() <=> $b->getId());

        return $elements;
    }
}
