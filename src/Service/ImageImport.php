<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Enregistre une image importée (picto, photo, logo…) dans un format propre pour l'impression des fiches.
 *
 * - Le fichier est réellement converti au format annoncé par son nom : un « .png » devient un vrai PNG
 *   (transparence gardée, sans perte), un « .jpg » un JPEG de haute qualité. On peut donc importer
 *   du PNG, JPG, WebP, BMP ou GIF : tout est rangé sous le même format.
 * - Les très grandes images (photo de téléphone) sont réduites à 2000 px de côté : assez pour une A4 nette.
 * - Une image jamais agrandie : agrandir n'ajoute aucun détail. Si elle est petite (moins de 600 px),
 *   un message prévient qu'elle risque d'être floue sur les fiches imprimées.
 *
 * Sans l'extension PHP GD, le fichier est simplement déplacé comme avant.
 */
class ImageImport
{
    /** Côté le plus long au-delà duquel l'image est réduite. */
    public const TAILLE_MAX = 2000;
    /** En dessous, l'image risque d'être floue à l'impression (A4, ~9 cm de large). */
    public const TAILLE_CONSEILLEE = 600;
    public const QUALITE_JPEG = 92;

    public const TYPES_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp', 'image/bmp', 'image/x-ms-bmp', 'image/gif'];
    public const MESSAGE_TYPE = 'Le fichier doit être une image PNG, JPG, WebP, BMP ou GIF.';
    public const ACCEPT_HTML = '.png,.jpg,.jpeg,.webp,.bmp,.gif,image/png,image/jpeg,image/webp,image/bmp,image/gif';

    public function __construct(private RequestStack $requestStack)
    {
    }

    /**
     * Range $fichier dans $dossier sous le nom $nom (son extension choisit le format : png ou jpg).
     * Remplace un fichier existant du même nom.
     */
    public function enregistrer(UploadedFile $fichier, string $dossier, string $nom): void
    {
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $cible = $dossier . '/' . $nom;
        $source = $fichier->getPathname();
        $nomOrigine = $fichier->getClientOriginalName();

        $image = $this->ouvrir($source);
        if ($image === null) {
            // GD absent ou format inconnu : comportement d'avant.
            if (is_file($cible)) {
                unlink($cible);
            }
            $fichier->move($dossier, $nom);

            return;
        }

        $this->ecrire($image, $cible);
        $this->prevenirSiPetite(imagesx($image), imagesy($image), $nomOrigine);
        imagedestroy($image);
        @unlink($source);
    }

    /** Vrai si l'image (fichier sur disque) a de la transparence : utile pour choisir PNG plutôt que JPG. */
    public function aDeLaTransparence(UploadedFile $fichier): bool
    {
        $type = $fichier->getMimeType();

        return in_array($type, ['image/png', 'image/webp', 'image/gif'], true);
    }

    /**
     * Convertit sur place un fichier déjà rangé (ex. BMP renommé en .png) au vrai format de son extension.
     * Retourne false si rien n'a été fait.
     */
    public function normaliserFichier(string $chemin): bool
    {
        $image = $this->ouvrir($chemin);
        if ($image === null) {
            return false;
        }
        $this->ecrire($image, $chemin);
        imagedestroy($image);

        return true;
    }

    public static function gdDisponible(): bool
    {
        return \function_exists('imagecreatefromstring');
    }

    private function ouvrir(string $chemin): ?\GdImage
    {
        if (!self::gdDisponible() || !is_file($chemin)) {
            return null;
        }
        $info = @getimagesize($chemin);
        if ($info === false) {
            return null;
        }
        $image = match ($info[2]) {
            IMAGETYPE_BMP => \function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($chemin) : false,
            IMAGETYPE_WEBP => \function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($chemin) : false,
            default => @imagecreatefromstring((string) file_get_contents($chemin)),
        };
        if (!$image instanceof \GdImage) {
            return null;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->redresser($image, $chemin);
        }

        return $this->reduire($image);
    }

    private function ecrire(\GdImage $image, string $cible): void
    {
        $temp = $cible . '.tmp';
        $ext = strtolower(pathinfo($cible, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            // Fond blanc sous les zones transparentes (le JPEG n'a pas de transparence).
            $fond = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
            imagecopy($fond, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imageinterlace($fond, true);
            imagejpeg($fond, $temp, self::QUALITE_JPEG);
            imagedestroy($fond);
        } else {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image, $temp, 6); // compression sans perte
        }
        if (is_file($cible)) {
            unlink($cible);
        }
        rename($temp, $cible);
    }

    private function reduire(\GdImage $image): \GdImage
    {
        $l = imagesx($image);
        $h = imagesy($image);
        $cote = max($l, $h);
        if ($cote <= self::TAILLE_MAX) {
            return $image;
        }
        $ratio = self::TAILLE_MAX / $cote;
        $nl = max(1, (int) round($l * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $petite = imagecreatetruecolor($nl, $nh);
        imagealphablending($petite, false);
        imagesavealpha($petite, true);
        imagefill($petite, 0, 0, imagecolorallocatealpha($petite, 0, 0, 0, 127));
        imagecopyresampled($petite, $image, 0, 0, 0, 0, $nl, $nh, $l, $h);
        imagedestroy($image);

        return $petite;
    }

    /** Photos de téléphone : applique l'orientation EXIF pour ne pas les enregistrer couchées. */
    private function redresser(\GdImage $image, string $chemin): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($chemin);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $tournee = imagerotate($image, $angle, 0);
        if ($tournee === false) {
            return $image;
        }
        imagedestroy($image);

        return $tournee;
    }

    private function prevenirSiPetite(int $l, int $h, string $nomOrigine): void
    {
        if (max($l, $h) >= self::TAILLE_CONSEILLEE) {
            return;
        }
        $session = $this->requestStack->getCurrentRequest()?->hasSession() ? $this->requestStack->getSession() : null;
        if ($session && method_exists($session, 'getFlashBag')) {
            $session->getFlashBag()->add('warning', sprintf(
                'Image « %s » enregistrée, mais elle est petite (%d × %d px) : elle risque d\'être floue sur les fiches imprimées. Pour une impression nette, importez une image d\'au moins %d px (idéalement 1000 px).',
                $nomOrigine, $l, $h, self::TAILLE_CONSEILLEE
            ));
        }
    }
}
