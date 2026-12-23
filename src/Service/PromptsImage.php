<?php

namespace App\Service;

use App\Entity\PromptImage;
use App\Repository\PromptImageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Prompts à donner à une IA pour créer le picto d'un nécessaire ou la photo d'un produit.
 * Textes d'origine : config/prompts_image/<clé>.txt. Textes modifiés par l'administrateur : table prompt_image.
 */
class PromptsImage
{
    public const LONGUEUR_MAX = 6000;

    /** Mot remplacé dans le texte => ce qu'il devient (lu dans le formulaire par _partials/prompt_a_copier.html.twig). */
    private const MOTS = [
        'nom' => 'le nom saisi',
        'precisions' => 'le texte de la fiche du lexique',
        'fournisseur' => 'le fournisseur',
        'reference' => 'la référence',
        'conditionnement' => 'l\'emballage et la contenance, par exemple « bidon 5 L »',
    ];

    /** Clé (type du nécessaire sans accent, ou « produit ») => nom affiché, icône, mots utilisables. */
    public const TYPES = [
        'tache' => ['nom' => 'Tâche', 'icone' => '✋', 'mots' => ['nom', 'precisions']],
        'materiel' => ['nom' => 'Matériel', 'icone' => '🧹', 'mots' => ['nom', 'precisions']],
        'materiel-mecanise' => ['nom' => 'Matériel mécanisé', 'icone' => '⚙️', 'mots' => ['nom', 'precisions']],
        'accessoire' => ['nom' => 'Accessoire', 'icone' => '🧤', 'mots' => ['nom', 'precisions']],
        'reutilisable' => ['nom' => 'Réutilisable', 'icone' => '♻️', 'mots' => ['nom', 'precisions']],
        'consommable' => ['nom' => 'Consommable', 'icone' => '🧻', 'mots' => ['nom', 'precisions', 'fournisseur', 'reference', 'conditionnement']],
        'produit' => ['nom' => 'Produit', 'icone' => '🧴', 'mots' => ['nom', 'fournisseur', 'reference', 'conditionnement']],
    ];

    public function __construct(
        private readonly PromptImageRepository $prompts,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%/config/prompts_image')]
        private readonly string $dossier,
    ) {
    }

    /** @return array<string, string> clé => texte en vigueur */
    public function textes(): array
    {
        $modifies = [];
        foreach ($this->prompts->findAll() as $prompt) {
            $modifies[$prompt->getCle()] = $prompt->getTexte();
        }
        $textes = [];
        foreach (array_keys(self::TYPES) as $cle) {
            $textes[$cle] = $modifies[$cle] ?? $this->origine($cle);
        }

        return $textes;
    }

    public function origine(string $cle): string
    {
        return $this->normaliser((string) file_get_contents($this->dossier.'/'.$cle.'.txt'));
    }

    /** @return array<string, string> mot => explication */
    public function mots(string $cle): array
    {
        return array_intersect_key(self::MOTS, array_flip(self::TYPES[$cle]['mots']));
    }

    /** Message d'erreur en français, ou null si le texte convient. */
    public function erreur(string $cle, string $texte): ?string
    {
        $texte = $this->normaliser($texte);
        if ($texte === '') {
            return 'Le prompt ne peut pas être vide.';
        }
        if (mb_strlen($texte) > self::LONGUEUR_MAX) {
            return 'Le prompt est trop long ('.self::LONGUEUR_MAX.' caractères maximum).';
        }
        preg_match_all('/\[\[(.*?)\]\]/u', $texte, $trouves);
        $inconnus = array_diff(array_unique($trouves[1]), self::TYPES[$cle]['mots']);
        if ($inconnus) {
            return 'Mot non reconnu : '.implode(', ', array_map(fn ($m) => '[['.$m.']]', $inconnus)).'. Utilisez seulement les mots proposés au-dessus du texte.';
        }

        return null;
    }

    /** Enregistre le texte. Identique au texte d'origine, il n'est plus compté comme modifié. */
    public function enregistrer(string $cle, string $texte): void
    {
        $texte = $this->normaliser($texte);
        $prompt = $this->prompts->find($cle);
        if ($texte === $this->origine($cle)) {
            if ($prompt) {
                $this->em->remove($prompt);
            }
        } elseif ($prompt) {
            $prompt->setTexte($texte);
        } else {
            $this->em->persist(new PromptImage($cle, $texte));
        }
        $this->em->flush();
    }

    private function normaliser(string $texte): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $texte));
    }
}
