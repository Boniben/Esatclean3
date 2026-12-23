<?php

namespace App\Service;

use App\Entity\Contrat;
use App\Entity\ContratDocument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Range les documents des contrats dans documents/contrats/, hors de public/ et hors Git :
 * on ne peut les ouvrir qu'en passant par l'application, qui vérifie le rôle.
 */
class ContratStockage
{
    /** Premiers octets attendus pour chaque extension. */
    private const SIGNATURES = [
        'pdf' => '%PDF-',
        'docx' => "PK\x03\x04",
        'doc' => "\xD0\xCF\x11\xE0",
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/documents/contrats')]
        private string $dossier,
    ) {
    }

    /** Message d'erreur si le fichier n'est pas utilisable, null sinon. */
    public function erreur(UploadedFile $fichier, string $type): ?string
    {
        $nom = $fichier->getClientOriginalName();
        if (!$fichier->isValid()) {
            return sprintf('« %s » n\'a pas pu être envoyé : il est peut-être trop lourd (maximum %d Mo).', $nom, floor(UploadedFile::getMaxFilesize() / 1048576));
        }

        $extension = strtolower($fichier->getClientOriginalExtension());
        $signature = self::SIGNATURES[$extension] ?? null;
        $debut = (string) file_get_contents($fichier->getPathname(), false, null, 0, 8);
        if (!in_array($extension, ContratDocument::TYPES[$type]['extensions'], true) || !str_starts_with($debut, $signature)) {
            return $type === ContratDocument::SIGNE
                ? sprintf('« %s » n\'est pas un fichier PDF : le contrat signé doit être un PDF.', $nom)
                : sprintf('« %s » n\'est pas un fichier Word : le contrat non signé doit être un .docx ou un .doc.', $nom);
        }

        return null;
    }

    public function enregistrer(UploadedFile $fichier, Contrat $contrat, string $type, ?string $deposePar, \DateTimeInterface $date): ContratDocument
    {
        $nom = sprintf('contrat-%d-%s-%s-%s.%s', $contrat->getId(), $type, $date->format('Ymd-His'), bin2hex(random_bytes(3)), strtolower($fichier->getClientOriginalExtension()));
        $nomOrigine = mb_substr($fichier->getClientOriginalName(), 0, 255);
        $fichier->move($this->dossier, $nom);
        $contrat->getDocument($type)?->setDateRemplacement($date); // la version en cours passe en archive

        return new ContratDocument($contrat, $type, $nom, $nomOrigine, $deposePar, $date);
    }

    public function chemin(ContratDocument $document): string
    {
        return $this->dossier . '/' . $document->getFichier();
    }

    public function existe(ContratDocument $document): bool
    {
        return is_file($this->chemin($document));
    }

    public function supprimer(ContratDocument $document): void
    {
        if ($this->existe($document)) {
            unlink($this->chemin($document));
        }
    }
}
