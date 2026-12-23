<?php

namespace App\Twig;

use App\Service\PromptsImage;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * prompts_image() : clé => texte en vigueur ; prompts_image_types() : clé => nom et icône.
 */
class PromptsImageExtension extends AbstractExtension
{
    public function __construct(private readonly PromptsImage $prompts)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('prompts_image', $this->prompts->textes(...)),
            new TwigFunction('prompts_image_types', fn (): array => PromptsImage::TYPES),
        ];
    }
}
