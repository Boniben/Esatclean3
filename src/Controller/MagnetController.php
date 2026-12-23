<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Declinaison;
use App\Entity\Magnet;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Entity\Temperature;
use App\Form\MagnetType;
use App\Repository\MagnetRepository;
use App\Service\MagnetDonnees;
use App\Service\MagnetLot;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Magnets : pense-bêtes imprimés à taille réelle pour les tableaux.
 *  - /admin/magnet : l'admin crée ses modèles (hauteur, cases, données affichées) ;
 *  - /magnet/produit|necessaire|client/{id} : choix des magnets d'un élément et impression.
 */
#[IsGranted('ROLE_MONITEUR')]
final class MagnetController extends AbstractController
{
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/magnet', name: 'app_magnet_index', methods: ['GET'])]
    public function index(MagnetRepository $repository): Response
    {
        return $this->render('magnet/index.html.twig', [
            'magnets' => $repository->findAllTries(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/magnet/new', name: 'app_magnet_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $magnet = new Magnet();
        if (!$request->isMethod('POST')) {
            // Une première case pour démarrer.
            $magnet->addCase((new \App\Entity\MagnetCase())->setLargeur('4'));
        }

        return $this->formulaire($request, $magnet, $entityManager, 'magnet/new.html.twig');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/magnet/{id}/edit', name: 'app_magnet_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Magnet $magnet, EntityManagerInterface $entityManager): Response
    {
        return $this->formulaire($request, $magnet, $entityManager, 'magnet/edit.html.twig');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/magnet/{id}/delete', name: 'app_magnet_delete', methods: ['POST'])]
    public function delete(Request $request, Magnet $magnet, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$magnet->getId(), $request->getPayload()->getString('_token'))) {
            $nom = $magnet->getNom();
            $entityManager->remove($magnet);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Le magnet « %s » a été supprimé.', $nom));
        }

        return $this->redirectToRoute('app_magnet_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/magnet/produit/{id}', name: 'app_magnet_produit', methods: ['GET'])]
    public function produit(Produit $produit, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        // Les magnets de ses sous-produits puis « MEO produit » de chacune de ses MEO actives s'affichent en dessous.
        $meos = array_filter($produit->getMeoProduits()->toArray(), fn (MeoProduit $m) => $m->isActif() !== false);

        return $this->imprimer($produit, $repository, $donnees, 'Produit « '.$produit->getNom().' »',
            $this->generateUrl('app_produit_show', ['id' => $produit->getId()]), [...$produit->getSousProduitsActifs(), ...$meos]);
    }

    #[Route('/magnet/sous-produit/{id}', name: 'app_magnet_sous_produit', methods: ['GET'])]
    public function sousProduit(SousProduit $sous, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($sous, $repository, $donnees, 'Sous-produit « '.$sous->getNomComplet().' »',
            $this->generateUrl('app_produit_show', ['id' => $sous->getProduit()->getId()]));
    }

    #[Route('/magnet/necessaire/{id}', name: 'app_magnet_necessaire', methods: ['GET'])]
    public function necessaire(Necessaire $necessaire, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($necessaire, $repository, $donnees, 'Nécessaire « '.$necessaire->getNom().' »',
            $this->generateUrl('app_necessaire_show', ['id' => $necessaire->getId()]), $necessaire->getSousConsommablesActifs());
    }

    #[Route('/magnet/sous-consommable/{id}', name: 'app_magnet_sous_consommable', methods: ['GET'])]
    public function sousConsommable(SousConsommable $sous, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($sous, $repository, $donnees, 'Sous-consommable « '.$sous->getNomComplet().' »',
            $this->generateUrl('app_necessaire_show', ['id' => $sous->getNecessaire()->getId()]));
    }

    #[Route('/magnet/client/{id}', name: 'app_magnet_client', methods: ['GET'])]
    public function client(Client $client, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($client, $repository, $donnees, 'Client « '.$client->getNom().' »',
            $this->generateUrl('app_client_show', ['id' => $client->getId()]));
    }

    #[Route('/magnet/meo-produit/{id}', name: 'app_magnet_meo_produit', methods: ['GET'])]
    public function meoProduit(MeoProduit $meo, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($meo, $repository, $donnees, 'MEO produit « '.MagnetLot::libelleMeo($meo).' »',
            $this->generateUrl('app_meo_produit_show', ['id' => $meo->getId()]));
    }

    #[Route('/magnet/temperature/{id}', name: 'app_magnet_temperature', methods: ['GET'])]
    public function temperature(Temperature $temperature, MagnetRepository $repository, MagnetDonnees $donnees): Response
    {
        return $this->imprimer($temperature, $repository, $donnees, 'Température « '.$temperature->getNom().' »',
            $this->generateUrl('app_temperature_show', ['id' => $temperature->getId()]));
    }

    /**
     * Page de choix et d'impression. Les magnets sont rangés par groupe :
     * l'élément lui-même, puis chacun des sous-produits et des MEO d'un produit ou
     * chacun des sous-consommables d'un consommable.
     *
     * @param array<MeoProduit|Declinaison> $dependants
     */
    private function imprimer(Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element, MagnetRepository $repository, MagnetDonnees $donnees, string $titre, string $retour, array $dependants = []): Response
    {
        $groupes = [['titre' => null, 'rendus' => array_map(fn (Magnet $m) => $donnees->rendu($m, $element), $repository->findPour($element))]];
        foreach ($dependants as $d) {
            $rendus = array_map(fn (Magnet $m) => $donnees->rendu($m, $d), $repository->findPour($d));
            if ($rendus) {
                $groupes[] = ['titre' => $d instanceof Declinaison ? $d->getCode().' – '.$d->getNomComplet() : 'MEO '.MagnetLot::libelleMeo($d), 'rendus' => $rendus];
            }
        }

        return $this->render('magnet/imprimer.html.twig', [
            'titre' => $titre,
            'retour' => $retour,
            'groupes' => $groupes,
            'nb_rendus' => array_sum(array_map(fn ($g) => count($g['rendus']), $groupes)),
        ]);
    }

    private function formulaire(Request $request, Magnet $magnet, EntityManagerInterface $entityManager, string $vue): Response
    {
        $form = $this->createForm(MagnetType::class, $magnet);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->nettoyer($magnet);
            $entityManager->persist($magnet);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Le magnet « %s » est enregistré.', $magnet->getNom()));

            return $this->redirectToRoute('app_magnet_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render($vue, [
            'magnet' => $magnet,
            'form' => $form,
            'fonds' => MagnetDonnees::FONDS,
            'textes' => MagnetDonnees::TEXTES,
        ]);
    }

    /** Renumérote les cases dans l'ordre affiché (champ position tenu par la page) et retire les données qui ne vont pas avec la cible. */
    private function nettoyer(Magnet $magnet): void
    {
        $cible = $magnet->getCible();
        $fonds = MagnetDonnees::FONDS[$cible] ?? [];
        $textes = MagnetDonnees::TEXTES[$cible] ?? [];
        $cases = $magnet->getCases()->toArray();
        usort($cases, fn ($a, $b) => $a->getPosition() <=> $b->getPosition());
        foreach ($cases as $position => $case) {
            $case->setPosition($position);
            if ($case->getFond() && !isset($fonds[$case->getFond()])) {
                $case->setFond(null);
            }
            if ($case->getTexteHaut() && !isset($textes[$case->getTexteHaut()])) {
                $case->setTexteHaut(null);
            }
            if ($case->getTexteMilieu() && !isset($textes[$case->getTexteMilieu()])) {
                $case->setTexteMilieu(null);
            }
            if ($case->getTexteBas() && !isset($textes[$case->getTexteBas()])) {
                $case->setTexteBas(null);
            }
        }
    }
}
