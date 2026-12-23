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
    public function erreur(UploadedFile $fichier): ?string
    {
        $nom = $fichier->getClientOriginalName();
        if (!$fichier->isValid()) {
            return sprintf('« %s » n\'a pas pu être envoyé : il est peut-être trop lourd (maximum %d Mo).', $nom, floor(UploadedFile::getMaxFilesize() / 1048576));
        }

        // Un .docx est une archive zip ; l'ancien format .doc ne peut pas être affiché dans l'application.
        $debut = (string) file_get_contents($fichier->getPathname(), false, null, 0, 4);
        if (strtolower($fichier->getClientOriginalExtension()) !== 'docx' || $debut !== "PK\x03\x04") {
            return sprintf('« %s » n\'est pas un fichier Word .docx. Dans Word : Fichier › Enregistrer sous › Document Word (.docx).', $nom);
        }

        return null;
    }

    public function enregistrer(UploadedFile $fichier, string $niveau, ?string $deposePar, \DateTimeInterface $date): ProcedureDocument
    {
        $nom = sprintf('%s-%s-%s.docx', $niveau, $date->format('Ymd-His'), bin2hex(random_bytes(3)));
        $nomOrigine = mb_substr($fichier->getClientOriginalName(), 0, 255);
        $fichier->move($this->dossier, $nom);

        return new ProcedureDocument($niveau, $nom, $nomOrigine, $deposePar, $date);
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
