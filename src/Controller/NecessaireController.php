<?php

namespace App\Controller;

use App\Controller\Traits\DeclinaisonsTrait;
use App\Controller\Traits\ImageImportTrait;
use App\Controller\Traits\ReactivationArticlesTrait;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\ReactivationArticles;
use App\Service\SuppressionReferentiel;
use App\Entity\Necessaire;
use App\Form\NecessaireType;
use App\Repository\LexiqueAImprimerRepository;
use App\Repository\NecessaireRepository;
use App\Repository\TypeNecessaireRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/necessaire')]
#[IsGranted('ROLE_MONITEUR')]
final class NecessaireController extends AbstractController
{
    use DeclinaisonsTrait;

    use ImageImportTrait;

    use ReactivationArticlesTrait;

    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    /**
     * Sans paramètre : choix du type (avec le nombre de nécessaires actifs de chacun).
     * ?type=ID : les nécessaires actifs de ce type ; ?type=aucun : ceux sans type.
     */
    #[Route(name: 'app_necessaire_index', methods: ['GET'])]
    public function index(Request $request, NecessaireRepository $necessaireRepository, TypeNecessaireRepository $typeRepository): Response
    {
        $actifs = $necessaireRepository->findAllActif();
        $types = $typeRepository->findBy([], ['nom' => 'ASC']);

        $compte = ['aucun' => 0];
        foreach ($actifs as $n) {
            $cle = $n->getTypeNecessaire()?->getId() ?? 'aucun';
            $compte[$cle] = ($compte[$cle] ?? 0) + 1;
        }

        $choix = $request->query->getString('type');
        $type = null;
        $necessaires = [];
        if ($choix !== '') {
            $type = $choix === 'aucun' ? null : $typeRepository->find((int) $choix);
            if ($choix !== 'aucun' && !$type) {
                return $this->redirectToRoute('app_necessaire_index');
            }
            $necessaires = array_values(array_filter($actifs, fn ($n) => $n->getTypeNecessaire() === $type));
            usort($necessaires, fn ($a, $b) => strcasecmp((string) $a->getNom(), (string) $b->getNom()));
        }

        return $this->render('necessaire/index.html.twig', [
            'types'       => $types,
            'compte'      => $compte,
            'choix'       => $choix,
            'type'        => $type,
            'necessaires' => $necessaires,
        ]);
    }

    #[Route('/inactif', name: 'app_necessaire_inactif', methods: ['GET'])]
    public function indexInactif(NecessaireRepository $necessaireRepository): Response
    {
        return $this->render('necessaire/index_inactif.html.twig', [
            'necessaires' => $necessaireRepository->findAllInactif(),
        ]);
    }

    /** Choix des sous-consommables et actions à réactiver avec leurs nécessaires. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/reactiver', name: 'app_necessaire_reactiver', methods: ['GET', 'POST'])]
    public function reactiver(Request $request, NecessaireRepository $necessaireRepository, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        return $this->choisirReactivation($request, $necessaireRepository, $entityManager, $reactivation, 'app_necessaire', 'sous-consommables');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_necessaire_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, NecessaireRepository $necessaireRepository, TypeNecessaireRepository $typeRepository): Response
    {
        $necessaire = new Necessaire();
        $suggestions = $this->suggestionsCodes($necessaireRepository, $typeRepository);

        // ?type=ID (depuis la liste d'un type) : type déjà choisi et code pré-rempli
        $typeDemande = $request->query->getInt('type');
        if ($typeDemande && ($type = $typeRepository->find($typeDemande))) {
            $necessaire->setTypeNecessaire($type);
            $necessaire->setCode($suggestions[$type->getId()]['code']);
        }

        $form = $this->createForm(NecessaireType::class, $necessaire);
        $form->handleRequest($request);
        $this->exigerPicto($form, $necessaire, null);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerDeclinaisons($form->get('sousConsommables'), $necessaire, $necessaireRepository);
            $entityManager->persist($necessaire);
            $entityManager->flush();
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $necessaire, null);

            return $this->redirectToRoute('app_necessaire_index', ['type' => $necessaire->getTypeNecessaire()?->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('necessaire/new.html.twig', [
            'necessaire' => $necessaire,
            'form' => $form,
            'suggestions' => $suggestions,
            'codes_existants' => $this->codesExistants($necessaireRepository, null),
        ]);
    }

    #[Route('/{id}', name: 'app_necessaire_show', methods: ['GET'])]
    public function show(Necessaire $necessaire): Response
    {
        return $this->render('necessaire/show.html.twig', [
            'necessaire' => $necessaire,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_necessaire_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager, NecessaireRepository $necessaireRepository, TypeNecessaireRepository $typeRepository, LexiqueAImprimerRepository $lexique): Response
    {
        $ancienType = $necessaire->getTypeNecessaire()?->getId();
        $ancienCode = $necessaire->getCode();
        $ancienPicto = $necessaire->getPictoFichier();
        $dernierNumero = $this->dernierNumero($necessaire);
        $form = $this->createForm(NecessaireType::class, $necessaire);
        $form->handleRequest($request);
        $this->exigerPicto($form, $necessaire, $ancienPicto);

        // Changer de type ferait perdre les sous-consommables : on repart de ce qui est enregistré.
        if ($form->isSubmitted() && $dernierNumero && !$necessaire->isConsommable()) {
            $this->addFlash('danger', 'Ce consommable a des sous-consommables : il ne peut pas changer de type. Supprimez-les d\'abord. Rien n\'a été enregistré.');

            return $this->redirectToRoute('app_necessaire_edit', ['id' => $necessaire->getId()], Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerDeclinaisons($form->get('sousConsommables'), $necessaire, $necessaireRepository, $dernierNumero);
            $entityManager->flush();
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $necessaire, $ancienPicto);
            if ($form->get('pictoFile')->getData()) {
                $lexique->signalerNouvelleImage($necessaire);
            }

            // Retour à la liste du type du nécessaire (ex. Tache), pas à la liste des types.
            return $this->redirectToRoute('app_necessaire_index', ['type' => $necessaire->getTypeNecessaire()?->getId() ?? 'aucun'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('necessaire/edit.html.twig', [
            'necessaire' => $necessaire,
            'form' => $form,
            'suggestions' => $this->suggestionsCodes($necessaireRepository, $typeRepository),
            'codes_existants' => $this->codesExistants($necessaireRepository, $necessaire),
            'type_origine' => $ancienType,
            'code_origine' => $ancienCode,
            'dernier_numero' => $dernierNumero,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_necessaire_delete', methods: ['POST'])]
    public function delete(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = (string) $necessaire->getNom();

        return $this->supprimerDesactive($request, $entityManager, $necessaire, 'app_necessaire_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_necessaire_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$necessaire->getId(), $this->jetonBascule($request))) {
            if (!$necessaire->isActif() && $reactivation->aChoisir($necessaire)) {
                return $this->versChoixReactivation($request, [$necessaire], 'app_necessaire');
            }
            $necessaire->setActif(!$necessaire->isActif());
            $now = new \DateTime();

            if (!$necessaire->isActif()) {
            $necessaire->setDateDesactivation($now);
            $this->annoncerDeclinaisonsDesactivees($necessaire->desactiverDeclinaisons($now), 'sous-consommable(s)');
            $actionsLiees = $necessaire->getActions(); // Récupère directement les actions via la relation
            $nbActionsDesactivees = 0;

            foreach ($actionsLiees as $action) {
                if ($action->isActif()) {
                    $action->setActif(false);
                    $action->setDateDesactivation($now);
                    $entityManager->persist($action);
                    $nbActionsDesactivees++;
                }
            }

            if ($nbActionsDesactivees > 0) {
                $this->addFlash('warning', sprintf(
                    'Le nécessaire a été désactivé. %d action(s) lié(es) ont également été désactivée(s).',
                    $nbActionsDesactivees
                ));
            } else {
                $this->addFlash('success', 'Le nécessaire a été désactivé (aucune action liée).');
            }
        } else {
            $necessaire->setDateDesactivation(null);
            $this->addFlash('success', 'Le nécessaire a été réactivé.');
        }

            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_necessaire_show', ['id' => $necessaire->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_necessaire_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, NecessaireRepository $necessaireRepository, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_necessaire', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_necessaire_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));

        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun nécessaire sélectionné.');
            return $this->redirectToRoute('app_necessaire_inactif');
        }

        $necessaires = $necessaireRepository->findBy(['id' => $ids, 'actif' => false]);
        if (array_filter($necessaires, fn (Necessaire $n) => $reactivation->aChoisir($n))) {
            return $this->versChoixReactivation($request, $necessaires, 'app_necessaire');
        }

        $count = 0;
        foreach ($necessaires as $necessaire) {
            if (!$necessaire->isActif()) {
                $necessaire->setActif(true);
                $necessaire->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d nécessaire(s) réactivé(s).', $count));
        return $this->redirectToRoute('app_necessaire_inactif');
    }

    /**
     * Range le picto dans public/PictoNecessairePNG sous le nom attendu par le reste
     * de l'application (CODE.png, ou _CODE.png pour un consommable).
     * Si le code ou le type change sans nouveau fichier, l'ancien picto est renommé.
     */
    /**
     * Pour chaque type : préfixe de code utilisé en base (le plus fréquent,
     * ex. MAT, REU, ACC, T, SUP, CON) et prochain code libre = plus grand numéro + 1
     * (ex. MAT.37). Désactivés compris, pour ne jamais réutiliser un numéro.
     * Type sans code encore : 3 premières lettres du nom, numéro 01.
     *
     * @return array<int, array{prefixe: string, code: string, nom: string}>
     */
    private function suggestionsCodes(NecessaireRepository $necessaireRepository, TypeNecessaireRepository $typeRepository): array
    {
        $stats = [];
        foreach ($necessaireRepository->findAll() as $n) {
            $typeId = $n->getTypeNecessaire()?->getId();
            if (!$typeId || !preg_match('/^([A-Za-z]+)\.(\d+)$/', trim((string) $n->getCode()), $m)) {
                continue;
            }
            $prefixe = strtoupper($m[1]);
            $s = $stats[$typeId][$prefixe] ?? ['nb' => 0, 'max' => -1, 'chiffres' => 2];
            $s['nb']++;
            $s['max'] = max($s['max'], (int) $m[2]);
            $s['chiffres'] = max($s['chiffres'], strlen($m[2]));
            $stats[$typeId][$prefixe] = $s;
        }

        $suggestions = [];
        foreach ($typeRepository->findAll() as $type) {
            $parPrefixe = $stats[$type->getId()] ?? [];
            if ($parPrefixe) {
                uasort($parPrefixe, fn ($a, $b) => $b['nb'] <=> $a['nb']);
                $prefixe = array_key_first($parPrefixe);
                $s = $parPrefixe[$prefixe];
                $numero = str_pad((string) ($s['max'] + 1), $s['chiffres'], '0', STR_PAD_LEFT);
            } else {
                $sansAccents = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $type->getNom()) ?: (string) $type->getNom();
                $prefixe = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $sansAccents), 0, 3)) ?: 'NEC';
                $numero = '01';
            }
            $suggestions[$type->getId()] = ['prefixe' => $prefixe, 'code' => $prefixe . '.' . $numero, 'nom' => (string) $type->getNom()];
        }

        return $suggestions;
    }

    /** Codes déjà pris (en majuscules), sauf celui du nécessaire modifié. @return string[] */
    private function codesExistants(NecessaireRepository $necessaireRepository, ?Necessaire $sauf): array
    {
        $codes = [];
        foreach ($necessaireRepository->findAll() as $n) {
            if ($n !== $sauf && $n->getCode()) {
                $codes[] = strtoupper(trim($n->getCode()));
            }
            foreach ($n->getSousConsommables() as $sous) {
                $codes[] = strtoupper($sous->getCode());
            }
        }

        return array_values(array_unique($codes));
    }

    /** Les fiches d'intervention n'affichent que le picto : il est obligatoire, sauf pour un support. */
    private function exigerPicto(FormInterface $form, Necessaire $necessaire, ?string $actuel): void
    {
        if (!$form->isSubmitted() || !$necessaire->getTypeNecessaire() || $necessaire->isSupport() || $form->get('pictoFile')->getData()) {
            return;
        }
        if (!$actuel || !is_file($this->getParameter('kernel.project_dir').'/public/PictoNecessairePNG/'.$actuel)) {
            $form->get('pictoFile')->addError(new FormError('Choisissez un picto : c\'est lui qui s\'affiche sur les fiches d\'intervention.'));
        }
    }

    private function enregistrerPicto(?UploadedFile $fichier, Necessaire $necessaire, ?string $ancienNom): void
    {
        $dossier = $this->getParameter('kernel.project_dir') . '/public/PictoNecessairePNG';
        $nom = $necessaire->getPictoFichier();
        if (!$nom) {
            return;
        }
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }

        if ($fichier) {
            if (is_file($dossier . '/' . $nom)) {
                unlink($dossier . '/' . $nom);
            }
            $this->imageImport->enregistrer($fichier, $dossier, $nom);
            return;
        }

        if ($ancienNom && $ancienNom !== $nom && is_file($dossier . '/' . $ancienNom) && !is_file($dossier . '/' . $nom)) {
            rename($dossier . '/' . $ancienNom, $dossier . '/' . $nom);
        }
    }
}
