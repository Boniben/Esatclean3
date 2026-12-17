<?php

namespace App\Controller;

use App\Entity\ActionChimique;
use App\Entity\Actions;
use App\Entity\Temperature;
use App\Entity\Fournisseur;
use App\Entity\SurfaceApplication;
use App\Entity\Client;
use App\Entity\Contenant;
use App\Entity\Contrat;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SitesClient;
use App\Entity\TypeSupport;
use App\Entity\TypeZone;
use App\Entity\ElementSecurite;
use App\Entity\Redacteur;
use App\Entity\TempsContact;
use App\Entity\Vigilance;
use App\Service\ImpactDesactivation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page « Impact de la désactivation » : affichée avant de désactiver une donnée de référence.
 * Elle liste ce qui sera désactivé en cascade et les fiches dont le voyant passera au rouge,
 * puis renvoie vers la route toggle-actif de la donnée pour valider.
 */
#[IsGranted('ROLE_ADMIN')]
final class ImpactDesactivationController extends AbstractController
{
    use RetourListeTrait;

    /** type d'URL => [classe, préfixe des routes, libellé] */
    private const TYPES = [
        'actions'      => [Actions::class, 'app_actions', 'l\'action'],
        'produit'      => [Produit::class, 'app_produit', 'le produit'],
        'meo_produit'  => [MeoProduit::class, 'app_meo_produit', 'la MEO produit'],
        'contenant'    => [Contenant::class, 'app_contenant', 'le contenant'],
        'moyen_dosage' => [MoyenDosage::class, 'app_moyen_dosage', 'le moyen de dosage'],
        'necessaire'   => [Necessaire::class, 'app_necessaire', 'le nécessaire'],
        'type_zone'    => [TypeZone::class, 'app_type_zone', 'le type de zone'],
        'type_support' => [TypeSupport::class, 'app_type_support', 'le type de support'],
        'vigilance'    => [Vigilance::class, 'app_vigilance', 'la vigilance'],
        'contrat'      => [Contrat::class, 'app_contrat', 'le contrat'],
        'client'       => [Client::class, 'app_client', 'le client'],
        'sites_client' => [SitesClient::class, 'app_sites_client', 'le site'],
        'temps_contact'    => [TempsContact::class, 'app_temps_contact', 'le temps de contact'],
        'element_securite' => [ElementSecurite::class, 'app_element_securite', 'l\'élément de sécurité'],
        'redacteur'        => [Redacteur::class, 'app_redacteur', 'le rédacteur'],
        'action_chimique'  => [ActionChimique::class, 'app_action_chimique', 'l\'action chimique'],
        'temperature'      => [Temperature::class, 'app_temperature', 'la température'],
        'fournisseur'      => [Fournisseur::class, 'app_fournisseur', 'le fournisseur'],
        'surface_application' => [SurfaceApplication::class, 'app_surface_application', 'la surface d\'application préférentielle'],
    ];

    #[Route('/impact-desactivation/{type}/{id}', name: 'app_impact_desactivation', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function impact(Request $request, string $type, int $id, EntityManagerInterface $em, ImpactDesactivation $impact): Response
    {
        if (!isset(self::TYPES[$type])) {
            throw $this->createNotFoundException();
        }
        [$classe, $prefixe, $libelle] = self::TYPES[$type];
        $element = $em->getRepository($classe)->find($id) ?? throw $this->createNotFoundException();

        if (!$element->isActif()) {
            $this->addFlash('info', 'Cet élément est déjà désactivé.');

            return $this->redirectToRoute($prefixe.'_show', ['id' => $id]);
        }

        return $this->render('impact_desactivation/index.html.twig', [
            'element'  => $element,
            'nom'      => self::nom($element),
            'libelle'  => $libelle,
            'prefixe'  => $prefixe,
            'impact'   => $impact->calculer($element),
            'retour'   => self::retourValide($request->query->getString('retour')),
        ]);
    }

    public static function nom(object $e): string
    {
        return match (true) {
            $e instanceof Actions    => $e->getLabel(),
            $e instanceof MeoProduit => 'n°'.$e->getId().($e->getProduit() ? ' ('.$e->getProduit()->getNom().')' : ''),
            $e instanceof Vigilance  => (string) $e->getDefinition(),
            $e instanceof TempsContact => $e->getTempsContact().' min',
            $e instanceof Redacteur  => (string) $e->getInitial(),
            $e instanceof SitesClient => $e->getNom().' ('.$e->getClient()?->getNom().')',
            $e instanceof Contrat    => $e->getNumero().' ('.$e->getSitesClient()?->getClient()?->getNom().' – '.$e->getSitesClient()?->getNom().')',
            default                  => (string) $e->getNom(),
        };
    }
}
