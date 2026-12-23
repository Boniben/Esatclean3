<?php

namespace App\Service;

use App\Entity\Client;
use App\Entity\Declinaison;
use App\Entity\Magnet;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Entity\Temperature;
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
            'couleur_produit' => 'Couleur du produit',
            'surface' => "Couleur de la surface d'application",
            'picto_temps_contact' => 'Picto du temps de contact',
        ],
        Magnet::CIBLE_CLIENT => [
            'logo' => 'Photo / logo du client',
        ],
        Magnet::CIBLE_MEO => [
            'picto_contenant' => 'Picto du contenant',
            'picto_contenant_couleur' => 'Picto du contenant sur couleur du produit',
            'picto_moyen_dosage' => 'Picto du moyen de dosage',
            'picto_moyen_dosage_couleur' => 'Picto du moyen de dosage sur couleur du produit',
            'picto_temps_contact' => 'Picto du temps de contact',
            'photo' => 'Photo du produit',
            'couleur_produit' => 'Couleur du produit',
        ],
        Magnet::CIBLE_TEMPERATURE => [
            'picto_temperature' => 'Picto de la température',
        ],
    ];

    /** Textes possibles, par cible. */
    public const TEXTES = [
        Magnet::CIBLE_NECESSAIRE => [
            'code' => 'Code',
            'nom' => 'Nom',
            'code_nom' => 'Code + nom',
            'type' => 'Type de nécessaire',
            'reference_client' => 'Référence client',
            'fournisseur' => 'Fournisseur',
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
        Magnet::CIBLE_MEO => [
            'code_meo' => 'Code MEO (produit.dosage)',
            'code' => 'Code du produit',
            'nom' => 'Nom du produit',
            'code_nom' => 'Code + nom du produit',
            'contenant' => 'Contenant',
            'eau' => "Volume d'eau",
            'volume_produit' => 'Volume de produit',
            'moyen_dosage' => 'Moyen de dosage',
            'temps_contact' => 'Temps de contact',
            'libre' => 'Texte libre',
        ],
        Magnet::CIBLE_TEMPERATURE => [
            'nom' => 'Nom',
            'libre' => 'Texte libre',
        ],
    ];

    /** Textes de nécessaire propres aux consommables (masqués pour les autres types). */
    public const TEXTES_CONSOMMABLE = ['reference_client', 'fournisseur'];

    /** Couleurs de produit écrites en toutes lettres (comme le picto MEO produit). */
    private const COULEURS = [
        'vert' => '#22c55e', 'green' => '#22c55e', 'rouge' => '#ef4444', 'red' => '#ef4444',
        'bleu' => '#3b82f6', 'blue' => '#3b82f6', 'jaune' => '#f4d40b', 'yellow' => '#f4d40b',
        'orange' => '#fb923c', 'violet' => '#a855f7', 'purple' => '#a855f7', 'rose' => '#ec4899',
        'pink' => '#ec4899', 'noir' => '#111827', 'black' => '#111827', 'blanc' => '#ffffff',
        'white' => '#ffffff', 'gris' => '#9ca3af', 'gray' => '#9ca3af', 'grey' => '#9ca3af',
        'marron' => '#92400e', 'brown' => '#92400e',
    ];

    /** Couleur CSS d'un produit (« vert », « #22c55e »…), ou null si inconnue. */
    public static function couleurProduit(?Produit $produit): ?string
    {
        $nom = mb_strtolower(trim((string) $produit?->getCouleur()));
        if ($nom === '') {
            return null;
        }
        if (preg_match('/^#[0-9a-f]{3,8}$/', $nom)) {
            return $nom;
        }

        return self::COULEURS[$nom] ?? null;
    }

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

    /**
     * Libellé du code pour chaque cible, en JSON ({"produit":"Code","meo_produit":"Code du produit"}) :
     * la page affiche le libellé de la cible choisie (« Nom » pour un nécessaire, pas « Nom du produit »).
     */
    public static function libellesDe(array $liste, string $code): string
    {
        return json_encode(array_map(fn (array $options) => $options[$code], array_filter($liste, fn (array $options) => isset($options[$code]))), JSON_UNESCAPED_UNICODE);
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

        $choix = array_flip(array_flip($choix));
        // « Texte libre » toujours en dernier dans la liste.
        $libre = array_search('libre', $choix, true);
        if ($libre !== false) {
            unset($choix[$libre]);
            $choix[$libre] = 'libre';
        }

        return $choix;
    }

    /**
     * Fond d'une case pour cet élément.
     *
     * @return array{image?: string, couleur?: string}|null
     */
    public function fond(?string $code, Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element): ?array
    {
        if (!$code) {
            return null;
        }
        if ($element instanceof Client) {
            return $code === 'logo' && $element->getPicto()
                ? ['image' => $this->packages->getUrl('PictoClientsPNG/'.$element->getPicto())]
                : null;
        }
        if ($element instanceof Temperature) {
            return $code === 'picto_temperature'
                ? ['image' => $this->packages->getUrl('PictoTemperaturePNG/'.($element->getPicto() ?: $element->getId().'.png'))]
                : null;
        }
        if ($element instanceof MeoProduit) {
            return match ($code) {
                'picto_contenant' => $element->getContenant() ? ['image' => $this->packages->getUrl('PictoContenantPNG/'.$element->getContenant()->getId().'.png')] : null,
                'picto_moyen_dosage' => $element->getMoyenDosage() ? ['image' => $this->packages->getUrl('PictoMoyenDosagePNG/'.$element->getMoyenDosage()->getId().'.png')] : null,
                'picto_temps_contact' => $element->getTempsContact() ? ['image' => $this->packages->getUrl('PictoTempContactPNG/'.$element->getTempsContact()->getId().'.png')] : null,
                'photo', 'couleur_produit' => $element->getProduit() ? $this->fond($code, $element->getProduit()) : null,
                // Picto posé sur la couleur du produit (comme la carte MEO produit).
                'picto_contenant_couleur', 'picto_moyen_dosage_couleur' => $this->surCouleur(
                    $this->fond(str_replace('_couleur', '', $code), $element),
                    self::couleurProduit($element->getProduit())
                ),
                default => null,
            };
        }
        if ($element instanceof SousConsommable) {
            return $code === 'picto' && $element->getPictoChemin()
                ? ['image' => $this->packages->getUrl($element->getPictoChemin())]
                : null;
        }
        // Un sous-produit : son picto à la place de la photo, le reste vient du produit.
        if ($element instanceof SousProduit) {
            return $code === 'photo'
                ? ($element->getPictoChemin() ? ['image' => $this->packages->getUrl($element->getPictoChemin())] : null)
                : $this->fond($code, $element->getProduit());
        }
        if ($element instanceof Necessaire) {
            return $code === 'picto' && $element->getPictoFichier()
                ? ['image' => $this->packages->getUrl('PictoNecessairePNG/'.$element->getPictoFichier())]
                : null;
        }

        return match ($code) {
            'photo' => $element->getPhoto() ? ['image' => $this->packages->getUrl('PhotoProduit/'.$element->getPhoto())] : null,
            'couleur_produit' => self::couleurProduit($element) ? ['couleur' => self::couleurProduit($element)] : null,
            'surface' => $element->getSurfaceApplication()?->getCouleur() ? ['couleur' => $element->getSurfaceApplication()->getCouleur()] : null,
            'picto_temps_contact' => $element->getTempsContact() ? ['image' => $this->packages->getUrl('PictoTempContactPNG/'.$element->getTempsContact()->getId().'.png')] : null,
            default => null,
        };
    }

    /** Ajoute une couleur de fond derrière une image (l'un ou l'autre peut manquer). */
    private function surCouleur(?array $fond, ?string $couleur): ?array
    {
        $resultat = ($fond ?? []) + ($couleur ? ['couleur' => $couleur] : []);

        return $resultat ?: null;
    }

    /** Texte d'un emplacement pour cet élément (chaîne vide si la donnée manque). */
    public function texte(?string $code, Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element): string
    {
        if (!$code) {
            return '';
        }
        if ($element instanceof Temperature) {
            return $code === 'nom' ? (string) $element->getNom() : '';
        }
        if ($element instanceof MeoProduit) {
            $produit = $element->getProduit();
            $avecUnite = fn ($valeur, $unite) => $valeur === null ? null : rtrim(rtrim(number_format((float) $valeur, 2, ',', ''), '0'), ',').($unite ? ' '.$unite->getNom() : '');

            return (string) match ($code) {
                'code_meo' => $produit ? $produit->getCode().($element->getMoyenDosage() ? '.'.$element->getMoyenDosage()->getCode() : '') : null,
                'code', 'nom', 'code_nom' => $produit ? $this->texte($code, $produit) : null,
                'contenant' => $element->getContenant()?->getNom(),
                'eau' => $element->getContenant() ? $avecUnite($element->getContenant()->getVolumeEau(), $element->getContenant()->getUniteVolume()) : null,
                'volume_produit' => $avecUnite($element->getVolumeProduit(), $element->getUniteVolume()),
                'moyen_dosage' => $element->getMoyenDosage()?->getNom(),
                'temps_contact' => $element->getTempsContact() ? $element->getTempsContact()->getTempsContact().' min' : null,
                default => null,
            };
        }
        if ($element instanceof Client) {
            return (string) match ($code) {
                'nom' => $element->getNom(),
                'sites' => implode(', ', array_map(fn ($s) => $s->getNom(), array_filter($element->getSitesClients()->toArray(), fn ($s) => $s->isActif() !== false))),
                default => null,
            };
        }

        $nom = $element instanceof Declinaison ? $element->getNomComplet() : $element->getNom();
        $valeur = match ($code) {
            'code' => $element->getCode(),
            'nom' => $nom,
            'code_nom' => trim(($element->getCode() ?? '').' '.($nom ?? '')),
            default => null,
        };
        if ($valeur !== null) {
            return (string) $valeur;
        }

        if ($element instanceof Necessaire || $element instanceof SousConsommable) {
            return (string) match ($code) {
                'type' => $element->getTypeNecessaire()?->getNom(),
                'reference_client' => $element->getReferenceClient(),
                'fournisseur' => $element->getFournisseur()?->getNom(),
                default => null,
            };
        }

        if ($element instanceof SousProduit) {
            return match ($code) {
                'reference_client' => (string) $element->getReferenceClient(),
                'fournisseurs' => (string) $element->getFournisseur()?->getNom(),
                default => $this->texte($code, $element->getProduit()),
            };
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
    public function rendu(Magnet $magnet, Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element): array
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
