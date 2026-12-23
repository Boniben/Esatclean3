<?php

namespace App\Entity;

use App\Repository\PromptImageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Texte d'un prompt modifié par l'administrateur. Un prompt sans ligne en base garde son texte d'origine
 * (App\Service\PromptsImage).
 */
#[ORM\Entity(repositoryClass: PromptImageRepository::class)]
class PromptImage
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 30)]
        private string $cle,
        #[ORM\Column(type: 'text')]
        private string $texte,
    ) {
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getTexte(): string
    {
        return $this->texte;
    }

    public function setTexte(string $texte): static
    {
        $this->texte = $texte;

        return $this;
    }
}
