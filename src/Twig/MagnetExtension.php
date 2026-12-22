<?php

namespace App\Twig;

use App\Service\MagnetDonnees;
use App\Service\MagnetLot;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * nb_nouveaux_magnets() : nombre de « Nouveaux magnets à imprimer » (pastille rouge du bandeau).
 * couleur_produit(produit) : couleur CSS du produit pour les fiches du lexique (jaune franc).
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
            // Couleur CSS d'un produit (« vert » → #22c55e), comme sur les magnets et les cartes MEO.
            // Le jaune des magnets (#f4d40b) tire sur l'orange à l'impression : jaune franc pour les fiches.
            new TwigFunction('couleur_produit', fn ($produit): ?string => \in_array(mb_strtolower(trim((string) $produit?->getCouleur())), ['jaune', 'yellow'], true) ? '#ffff00' : MagnetDonnees::couleurProduit($produit)),
        ];
    }
}
