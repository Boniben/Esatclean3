<?php

namespace App\Controller\Traits;

use App\Entity\Declinaison;
use App\Entity\Necessaire;
use App\Entity\Produit;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réactivation d'articles qui ont des déclinaisons : une page intermédiaire demande lesquelles
 * réactiver avec eux. À utiliser avec RetourListeTrait.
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
    private function choisirReactivation(Request $request, ObjectRepository $depot, EntityManagerInterface $em, string $prefixe, string $libelleSous): Response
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
            $choisies = array_map('intval', $request->getPayload()->all('sous'));
            $nbSous = 0;
            foreach ($articles as $article) {
                $nb = $article->choisirDeclinaisonsActives($choisies);
                $nbSous += $nb;
                $article->setActif(true);
                $article->setDateDesactivation(null);
                if (!$nb && !$article->getDeclinaisons()->isEmpty()) {
                    $this->addFlash('warning', sprintf('%s est réactivé sans aucun de ses %s : pensez à remplir sa référence et son fournisseur sur sa page « Modifier ».', $article->getCode(), $libelleSous));
                }
                if ($article instanceof Produit) {
                    $this->rappelerRemplacement($article);
                }
            }
            $em->flush();
            $this->addFlash('success', sprintf('Réactivé : %s (%d %s).',
                implode(', ', array_map(fn ($a) => $a->getCode(), $articles)), $nbSous, $nbSous > 1 ? $libelleSous : rtrim($libelleSous, 's')));

            return $this->redirect($retour, Response::HTTP_SEE_OTHER);
        }

        return $this->render('reactivation/choix.html.twig', [
            'articles' => $articles,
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
                'Attention : ce produit avait été remplacé par %s. Ses MEO produit et ses actions restent désactivées, et les fiches utilisent toujours %s.',
                $nouveau->getLibelle(),
                $nouveau->getCode()
            ));
        }
    }
}
