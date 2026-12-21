<?php

namespace App\Twig;

use App\Service\MagnetLot;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * nb_nouveaux_magnets() : nombre de « Nouveaux magnets à imprimer » (pastille rouge du bandeau).
 */
class MagnetExtension extends AbstractExtension
{
    private ?int $nb = null;

    public function __construct(private readonly MagnetLot $lot)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('nb_nouveaux_magnets', fn (): int => $this->nb ??= count($this->lot->nouveaux())),
        ];
    }
}
