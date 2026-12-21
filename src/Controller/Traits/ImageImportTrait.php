<?php

namespace App\Controller\Traits;

use App\Service\ImageImport;
use Symfony\Contracts\Service\Attribute\Required;

/** Donne accès au service qui enregistre les images importées dans un format propre pour l'impression. */
trait ImageImportTrait
{
    private ImageImport $imageImport;

    #[Required]
    public function setImageImport(ImageImport $imageImport): void
    {
        $this->imageImport = $imageImport;
    }
}
