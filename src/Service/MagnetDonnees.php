<?php

namespace App\Service;

use App\Entity\Client;
use App\Entity\Magnet;
use App\Entity\Necessaire;
use App\Entity\Produit;
use Symfony\Component\Asset\Packages;

/**
 * Données qu'un magnet peut afficher : la liste des choix (pour l'admin) et
 * leur valeur pour un produit, un nécessaire ou un client donné (pour l'impression).
 */
class MagnetDonnees
{
    /** Fonds possibles, par cible. */
    public const FONDS = [
        Magnet::CIBLE_NECESSAIRE => [
            'picto' => 'Picto du nécessaire',
        ],
        Magnet::CIBLE_PRODUIT => [
            'photo' => 'Photo du produit',
            'surface' => "Couleur de la surface d'application",
            'picto_temps_contact' => 'Picto du temps de contact',
        ],
        Magnet::CIBLE_CLIENT => [
            'logo' => 'Photo / logo du client',
        ],
    ];

    /** Textes possibles, par cible. */
    public const TEXTES = [
        Magnet::CIBLE_NECESSAIRE => [
            'code' => 'Code',
            'nom' => 'Nom',
            'code_nom' => 'Code + nom',
            'type' => 'Type de nécessaire',
            'libre' => 'Texte libre',
        ],
        Magnet::CIBLE_PRODUIT => [
            'code' => 'Code',
            'nom' => 'Nom',
            'code_nom' => 'Code + nom',
            'couleur' => 'Couleur',
            'ph' => 'pH',
            'temps_contact' => 'Temps de contact',
            'surface' => "Surface d'application",
            'fournisseurs' => 'Fournisseurs',
            'reference_client' => 'Référence client',
            'libre' => 'Texte libre',
        ],
        Magnet::CIBLE_CLIENT => [
            'nom' => 'Nom',
            'sites' => 'Sites du client',
            'libre' => 'Texte libre',
        ],
    ];

    public function __construct(private readonly Packages $packages)
    {
    }

    /** Choix de fond pour le formulaire (libellé => code), sans doublon entre produit et nécessaire. @return array<string, string> */
    public static function choixFonds(): array
    {
        return self::choix(self::FONDS);
    }

    /** @return array<string, string> libellé => code */
    public static function choixTextes(): array
    {
        return self::choix(self::TEXTES);
    }

    /** Cibles (« produit necessaire ») qui proposent ce code, pour filtrer la liste dans la page. */
    public static function ciblesDe(array $liste, string $code): string
    {
        return implode(' ', array_keys(array_filter($liste, fn (array $options) => isset($options[$code]))));
    }

    /** @param array<string, array<string, string>> $liste */
    private static function choix(array $liste): array
    {
        $choix = [];
        foreach ($liste as $options) {
            foreach ($options as $code => $libelle) {
                $choix[$libelle] = $code;
            }
        }

        return array_flip(array_flip($choix));
    }

    /**
     * Fond d'une case pour cet élément.
     *
     * @return array{image?: string, couleur?: string}|null
     */
    public function fond(?string $code, Produit|Necessaire|Client $element): ?array
    {
        if (!$code) {
            return null;
        }
        if ($element instanceof Client) {
            return $code === 'logo' && $element->getPicto()
                ? ['image' => $this->packages->getUrl('PictoClientsPNG/'.$element->getPicto())]
                : null;
        }
        if ($element instanceof Necessaire) {
            return $code === 'picto' && $element->getPictoFichier()
                ? ['image' => $this->packages->getUrl('PictoNecessairePNG/'.$element->getPictoFichier())]
                : null;
        }

        return match ($code) {
            'photo' => $element->getPhoto() ? ['image' => $this->packages->getUrl('PhotoProduit/'.$element->getPhoto())] : null,
            'surface' => $element->getSurfaceApplication()?->getCouleur() ? ['couleur' => $element->getSurfaceApplication()->getCouleur()] : null,
            'picto_temps_contact' => $element->getTempsContact() ? ['image' => $this->packages->getUrl('PictoTempContactPNG/'.$element->getTempsContact()->getId().'.png')] : null,
            default => null,
        };
    }

    /** Texte d'un emplacement pour cet élément (chaîne vide si la donnée manque). */
    public function texte(?string $code, Produit|Necessaire|Client $element): string
    {
        if (!$code) {
            return '';
        }
        if ($element instanceof Client) {
            return (string) match ($code) {
                'nom' => $element->getNom(),
                'sites' => implode(', ', array_map(fn ($s) => $s->getNom(), array_filter($element->getSitesClients()->toArray(), fn ($s) => $s->isActif() !== false))),
                default => null,
            };
        }

        $valeur = match ($code) {
            'code' => $element->getCode(),
            'nom' => $element->getNom(),
            'code_nom' => trim(($element->getCode() ?? '').' '.($element->getNom() ?? '')),
            default => null,
        };
        if ($valeur !== null) {
            return (string) $valeur;
        }

        if ($element instanceof Necessaire) {
            return $code === 'type' ? (string) $element->getTypeNecessaire()?->getNom() : '';
        }

        return (string) match ($code) {
            'couleur' => $element->getCouleur(),
            'ph' => $element->getPhAffiche() !== null ? 'pH '.$element->getPhAffiche() : null,
            'temps_contact' => $element->getTempsContact() ? $element->getTempsContact()->getTempsContact().' min' : null,
            'surface' => $element->getSurfaceApplication()?->getNom(),
            'fournisseurs' => implode(', ', array_map(fn ($f) => $f->getNom(), $element->getFournisseurs()->toArray())),
            'reference_client' => $element->getReferenceClient(),
            default => null,
        };
    }

    /**
     * Tout ce qu'il faut pour dessiner un magnet pour cet élément.
     *
     * @return array{magnet: Magnet, cases: list<array{largeur: float, fond: ?array, textes: array<string, array{texte: string, taille: ?int}>}>}
     */
    public function rendu(Magnet $magnet, Produit|Necessaire|Client $element): array
    {
        $cases = [];
        foreach ($magnet->getCases() as $case) {
            $textes = [];
            foreach ($case->getTextes() as $place => $t) {
                // « Texte libre » : encadré vide, rempli sur la page d'impression.
                $libre = $t['donnee'] === 'libre';
                $textes[$place] = ['texte' => $libre ? '' : $this->texte($t['donnee'], $element), 'taille' => $t['taille'], 'libre' => $libre];
            }
            $cases[] = [
                'largeur' => (float) $case->getLargeur(),
                'fond' => $this->fond($case->getFond(), $element),
                'textes' => $textes,
            ];
        }

        return ['magnet' => $magnet, 'cases' => $cases];
    }
}
