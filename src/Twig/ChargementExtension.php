<?php

namespace App\Twig;

use App\Entity\Contrat;
use App\Repository\FicheChargementRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** nb_chargements_a_revoir(contrat) : fiches des besoins au chargement « Quantité à revoir » (de ce contrat, ou en tout). */
class ChargementExtension extends AbstractExtension
{
    /** @var array<int, int>|null */
    private ?array $parContrat = null;

    public function __construct(private readonly FicheChargementRepository $chargements)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('nb_chargements_a_revoir', $this->nombre(...))];
    }

    private function nombre(?Contrat $contrat = null): int
    {
        $this->parContrat ??= $this->chargements->compterARevoir();

        return $contrat ? $this->parContrat[$contrat->getId()] ?? 0 : array_sum($this->parContrat);
    }
}
