<?php

namespace App\Entity\Traits;

use App\Entity\Declinaison;

/** Désactivation et réactivation des déclinaisons avec leur article (produit ou consommable). */
trait DeclinaisonsCascadeTrait
{
    /** Désactive les déclinaisons actives, à la même date que l'article. @return list<Declinaison> */
    public function desactiverDeclinaisons(\DateTimeInterface $date): array
    {
        $desactivees = $this->getDeclinaisonsActives();
        foreach ($desactivees as $sous) {
            $sous->setActif(false, $date);
        }

        return $desactivees;
    }

    /**
     * Déclinaisons à proposer cochées quand on réactive l'article : celles désactivées avec lui
     * (même date), pas celles qui l'avaient été avant à la main. Une déclinaison restée active
     * sous un article désactivé avant que les deux soient liés en fait partie.
     *
     * @return list<Declinaison>
     */
    public function getDeclinaisonsDesactiveesAvec(): array
    {
        $date = $this->getDateDesactivation()?->format('Y-m-d H:i:s');

        return array_values(array_filter($this->getDeclinaisons()->toArray(), fn (Declinaison $s) => $s->isActif()
            || ($date !== null && $s->getDateDesactivation()?->format('Y-m-d H:i:s') === $date)));
    }

    /** Réactive les déclinaisons choisies ; les autres sont (ou restent) désactivées. @param int[] $ids */
    public function choisirDeclinaisonsActives(array $ids): int
    {
        $n = 0;
        foreach ($this->getDeclinaisons() as $sous) {
            $sous->setActif(in_array($sous->getId(), $ids, true));
            $n += $sous->isActif() ? 1 : 0;
        }

        return $n;
    }
}
