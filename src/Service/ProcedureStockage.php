<?php

namespace App\Service;

use App\Entity\ProcedureDocument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Range les fichiers des procédures dans documents/procedures/, hors de public/ :
 * on ne peut les ouvrir qu'en passant par l'application, qui vérifie le rôle.
 */
class ProcedureStockage
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/documents/procedures')]
        private string $dossier,
    ) {
    }

    /** Message d'erreur si le fichier n'est pas utilisable, null sinon. */
    public function erreur(UploadedFile $fichier, string $format): ?string
    {
        $nom = $fichier->getClientOriginalName();
        if (!$fichier->isValid()) {
            return sprintf('« %s » n\'a pas pu être envoyé : il est peut-être trop lourd (maximum %d Mo).', $nom, floor(UploadedFile::getMaxFilesize() / 1048576));
        }

        $debut = (string) file_get_contents($fichier->getPathname(), false, null, 0, 1024);
        $extension = strtolower($fichier->getClientOriginalExtension());
        if ($format === ProcedureDocument::PDF) {
            return $extension === 'pdf' && str_contains($debut, '%PDF-') ? null : sprintf('« %s » n\'est pas un fichier PDF.', $nom);
        }

        $estWord = ($extension === 'docx' && str_starts_with($debut, "PK\x03\x04"))
            || ($extension === 'doc' && str_starts_with($debut, "\xD0\xCF\x11\xE0"));

        return $estWord ? null : sprintf('« %s » n\'est pas un fichier Word (.docx ou .doc).', $nom);
    }

    public function enregistrer(UploadedFile $fichier, string $niveau, string $format, ?string $deposePar, \DateTimeInterface $date): ProcedureDocument
    {
        $nom = sprintf('%s-%s-%s.%s', $niveau, $date->format('Ymd-His'), bin2hex(random_bytes(3)), strtolower($fichier->getClientOriginalExtension()));
        $nomOrigine = mb_substr($fichier->getClientOriginalName(), 0, 255);
        $fichier->move($this->dossier, $nom);

        return new ProcedureDocument($niveau, $format, $nom, $nomOrigine, $deposePar, $date);
    }

    public function chemin(ProcedureDocument $document): string
    {
        return $this->dossier . '/' . $document->getFichier();
    }

    public function existe(ProcedureDocument $document): bool
    {
        return is_file($this->chemin($document));
    }

    public function supprimer(ProcedureDocument $document): void
    {
        if ($this->existe($document)) {
            unlink($this->chemin($document));
        }
    }
}
