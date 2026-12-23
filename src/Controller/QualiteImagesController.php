<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Declinaison;
use App\Entity\Contenant;
use App\Entity\ElementSecurite;
use App\Entity\MoyenDosage;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Entity\Temperature;
use App\Entity\TempsContact;
use App\Entity\TypeSupport;
use App\Entity\TypeZone;
use App\Entity\Vigilance;
use App\Service\ImageImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Bilan des images rangées dans public/ : taille en pixels, vrai format, voyant de netteté à l'impression.
 * Permet aussi de convertir en vrai PNG les fichiers d'un autre format renommés en .png (BMP…).
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/images')]
final class QualiteImagesController extends AbstractController
{
    /** Dossier => [titre, entité, champ qui porte le nom du fichier (null = Nécessaire), route de modification]. */
    private const DOSSIERS = [
        'PictoNecessairePNG' => ['Nécessaires', Necessaire::class, null, 'app_necessaire_edit'],
        SousConsommable::DOSSIER_PICTO => ['Sous-consommables', SousConsommable::class, 'picto', 'app_necessaire_edit'],
        SousProduit::DOSSIER_PICTO => ['Sous-produits', SousProduit::class, 'picto', 'app_produit_edit'],
        'PictoVigilancePNG' => ['Vigilances', Vigilance::class, 'picto', 'app_vigilance_edit'],
        'PictoElementSecuritePNG' => ['Éléments de sécurité', ElementSecurite::class, 'picto', 'app_element_securite_edit'],
        'PictoTypeSupportPNG' => ['Types de support', TypeSupport::class, 'picto', 'app_type_support_edit'],
        'PictoTypeZonePNG' => ['Types de zone', TypeZone::class, 'picto', 'app_type_zone_edit'],
        'PictoContenantPNG' => ['Contenants', Contenant::class, 'picto', 'app_contenant_edit'],
        'PictoMoyenDosagePNG' => ['Moyens de dosage', MoyenDosage::class, 'picto', 'app_moyen_dosage_edit'],
        'PictoTempContactPNG' => ['Temps de contact', TempsContact::class, 'picto', 'app_temps_contact_edit'],
        'PictoTemperaturePNG' => ['Températures', Temperature::class, 'picto', 'app_temperature_edit'],
        'PictoClientsPNG' => ['Clients', Client::class, 'picto', 'app_client_edit'],
        'PhotoProduit' => ['Photos produit', Produit::class, 'photo', 'app_produit_edit'],
        'PictoDiversPNG' => ['Pictos divers (fichiers fixes)', null, null, null],
    ];

    /** Sous ce côté (px), l'image est franchement floue sur une fiche A4. */
    private const TAILLE_FLOUE = 300;

    public function __construct(private EntityManagerInterface $em, private ImageImport $imageImport)
    {
    }

    #[Route('', name: 'app_qualite_images', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tout = $request->query->getBoolean('tout');
        $groupes = [];
        $totaux = ['rouge' => 0, 'orange' => 0, 'vert' => 0, 'fauxFormat' => 0];

        foreach (self::DOSSIERS as $dossier => [$titre, $classe, $champ, $route]) {
            $lignes = [];
            foreach ($this->fichiers($dossier) as $fichier) {
                $info = @getimagesize($this->chemin($dossier, $fichier));
                $cote = $info ? max($info[0], $info[1]) : 0;
                $voyant = $cote < self::TAILLE_FLOUE ? 'rouge' : ($cote < ImageImport::TAILLE_CONSEILLEE ? 'orange' : 'vert');
                $fauxFormat = $info && $this->formatReel($info[2]) !== $this->formatAnnonce($fichier);
                ++$totaux[$voyant];
                $totaux['fauxFormat'] += $fauxFormat ? 1 : 0;
                if (!$tout && $voyant === 'vert' && !$fauxFormat) {
                    continue;
                }
                $element = $classe ? $this->element($classe, $champ, $fichier) : null;
                $lignes[] = [
                    'fichier' => $fichier,
                    'url' => $dossier . '/' . $fichier,
                    'largeur' => $info[0] ?? 0,
                    'hauteur' => $info[1] ?? 0,
                    'format' => $info ? $this->formatReel($info[2]) : '?',
                    'fauxFormat' => $fauxFormat,
                    'voyant' => $voyant,
                    'nom' => $element ? $this->libelle($element) : null,
                    'lien' => $element && $route ? $this->generateUrl($route, ['id' => $element instanceof Declinaison ? $element->getParent()->getId() : $element->getId()]) : null,
                ];
            }
            usort($lignes, fn ($a, $b) => max($a['largeur'], $a['hauteur']) <=> max($b['largeur'], $b['hauteur']));
            $groupes[] = ['titre' => $titre, 'dossier' => $dossier, 'lignes' => $lignes, 'total' => count($this->fichiers($dossier))];
        }

        return $this->render('qualite_images/index.html.twig', [
            'groupes' => $groupes,
            'totaux' => $totaux,
            'tout' => $tout,
            'gd' => ImageImport::gdDisponible(),
            'tailleConseillee' => ImageImport::TAILLE_CONSEILLEE,
            'tailleFloue' => self::TAILLE_FLOUE,
        ]);
    }

    /** Réécrit en vrai PNG (ou JPEG) les fichiers dont le contenu ne correspond pas à l'extension. Sans perte. */
    #[Route('/convertir', name: 'app_qualite_images_convertir', methods: ['POST'])]
    public function convertir(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('convertir_images', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $n = 0;
        foreach (array_keys(self::DOSSIERS) as $dossier) {
            foreach ($this->fichiers($dossier) as $fichier) {
                $chemin = $this->chemin($dossier, $fichier);
                $info = @getimagesize($chemin);
                if ($info && $this->formatReel($info[2]) !== $this->formatAnnonce($fichier) && $this->imageImport->normaliserFichier($chemin)) {
                    ++$n;
                }
            }
        }
        $this->addFlash($n ? 'success' : 'warning', $n
            ? sprintf('%d image(s) converties au bon format. Leur taille en pixels ne change pas : seules de nouvelles images plus grandes les rendront nettes.', $n)
            : 'Aucune image à convertir.');

        return $this->redirectToRoute('app_qualite_images');
    }

    /** @return string[] */
    private function fichiers(string $dossier): array
    {
        $dir = $this->getParameter('kernel.project_dir') . '/public/' . $dossier;
        if (!is_dir($dir)) {
            return [];
        }
        $fichiers = array_values(array_filter(scandir($dir) ?: [], fn ($f) => preg_match('/\.(png|jpe?g)$/i', $f)));
        sort($fichiers, SORT_NATURAL | SORT_FLAG_CASE);

        return $fichiers;
    }

    private function chemin(string $dossier, string $fichier): string
    {
        return $this->getParameter('kernel.project_dir') . '/public/' . $dossier . '/' . $fichier;
    }

    private function formatAnnonce(string $fichier): string
    {
        return preg_match('/\.png$/i', $fichier) ? 'PNG' : 'JPEG';
    }

    private function formatReel(int $type): string
    {
        return match ($type) {
            IMAGETYPE_PNG => 'PNG',
            IMAGETYPE_JPEG => 'JPEG',
            IMAGETYPE_BMP => 'BMP',
            IMAGETYPE_GIF => 'GIF',
            IMAGETYPE_WEBP => 'WebP',
            default => 'autre',
        };
    }

    private function element(string $classe, ?string $champ, string $fichier): ?object
    {
        if ($champ !== null) {
            return $this->em->getRepository($classe)->findOneBy([$champ => $fichier]);
        }
        // Nécessaires : fichier = [_]CODE.png
        $code = preg_replace('/^_|\.png$/i', '', $fichier);
        foreach ($this->em->getRepository(Necessaire::class)->findBy(['code' => $code]) as $n) {
            if ($n->getPictoFichier() === $fichier) {
                return $n;
            }
        }

        return null;
    }

    private function libelle(object $e): string
    {
        foreach (['getNomComplet', 'getNom', 'getDefinition', 'getCode'] as $m) {
            if (method_exists($e, $m) && $e->$m()) {
                return (string) $e->$m();
            }
        }
        if ($e instanceof TempsContact) {
            return 'Temps de contact ' . $e->getTempsContact();
        }

        return '#' . $e->getId();
    }
}
