<?php

namespace App\Controller\Traits;

use App\Entity\Declinaison;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Service\ReactivationArticles;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réactivation d'un produit ou d'un nécessaire : une page intermédiaire demande ce qu'on
 * réactive avec lui (déclinaisons, MEO produit, actions). À utiliser avec RetourListeTrait.
 */
trait ReactivationArticlesTrait
{
    /** @param list<Produit|Necessaire> $articles */
    private function versChoixReactivation(Request $request, array $articles, string $prefixe): Response
    {
        return $this->redirectToRoute($prefixe.'_reactiver', array_filter([
            'ids' => array_map(fn ($a) => $a->getId(), $articles),
            'retour' => self::retourValide($request->query->getString('retour')),
        ]), Response::HTTP_SEE_OTHER);
    }

    /** @param ObjectRepository<Produit|Necessaire> $depot */
    private function choisirReactivation(Request $request, ObjectRepository $depot, EntityManagerInterface $em, ReactivationArticles $reactivation, string $prefixe, string $libelleSous): Response
    {
        $retour = self::retourValide($request->query->getString('retour')) ?? $this->generateUrl($prefixe.'_inactif');
        $ids = array_map('intval', $request->isMethod('POST') ? $request->getPayload()->all('ids') : $request->query->all('ids'));
        $articles = $ids ? $depot->findBy(['id' => $ids, 'actif' => false], ['code' => 'ASC']) : [];
        if (!$articles) {
            $this->addFlash('info', 'Rien à réactiver : ces éléments sont déjà actifs.');

            return $this->redirect($retour, Response::HTTP_SEE_OTHER);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('reactiver_articles', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton invalide.');
            }
            $lire = fn (string $cle): array => array_map('intval', $request->getPayload()->all($cle));
            $bilan = $reactivation->appliquer($articles, $lire('sous'), $lire('meos'), $lire('actions'));
            $em->flush();
            foreach ($bilan['sansSous'] as $article) {
                $this->addFlash('warning', sprintf('%s est réactivé sans aucun de ses %s : pensez à remplir sa référence et son fournisseur sur sa page « Modifier ».', $article->getCode(), $libelleSous));
            }
            foreach ($articles as $article) {
                if ($article instanceof Produit) {
                    $this->rappelerRemplacement($article);
                }
            }
            $details = array_filter([
                $bilan['sous'] ? $bilan['sous'].' '.($bilan['sous'] > 1 ? $libelleSous : rtrim($libelleSous, 's')) : null,
                $bilan['meos'] ? $bilan['meos'].' MEO produit' : null,
                $bilan['actions'] ? $bilan['actions'].($bilan['actions'] > 1 ? ' actions' : ' action') : null,
            ]);
            $this->addFlash('success', sprintf('Réactivé : %s%s.',
                implode(', ', array_map(fn ($a) => $a->getCode(), $articles)), $details ? ' avec '.implode(', ', $details) : ''));

            return $this->redirect($retour, Response::HTTP_SEE_OTHER);
        }

        return $this->render('reactivation/choix.html.twig', [
            'articles' => $articles,
            'groupes' => $reactivation->groupes($articles),
            'libelle_sous' => $libelleSous,
            'prefixe' => $prefixe,
            'retour' => $retour,
        ]);
    }

    /** @param list<Declinaison> $sous */
    private function annoncerDeclinaisonsDesactivees(array $sous, string $libelle): void
    {
        if ($sous) {
            $this->addFlash('info', sprintf('%d %s désactivé(s) aussi : %s.', count($sous), $libelle,
                implode(', ', array_map(fn (Declinaison $s) => $s->getCode(), $sous))));
        }
    }

    private function rappelerRemplacement(Produit $produit): void
    {
        if ($nouveau = $produit->getRemplacePar()) {
            $this->addFlash('warning', sprintf(
                'Attention : ce produit avait été remplacé par %s. Les fiches utilisent toujours %s.',
                $nouveau->getLibelle(),
                $nouveau->getCode()
            ));
        }
    }
}
