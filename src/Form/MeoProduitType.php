<?php

namespace App\Form;

use App\Entity\Contenant;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Produit;
use App\Entity\TempsContact;
use App\Entity\UniteVolume;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class MeoProduitType extends AbstractType
{
    public function __construct(private ProduitRepository $produitRepository)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Les listes sont cachées et pilotées par l'écran « picto cliquable » :
            // pas de « required » HTML (un champ caché requis bloquerait l'envoi),
            // le produit reste obligatoire côté serveur.
            ->add('volumeProduit', TextType::class, [
                'required' => false,
                'attr' => [
                    'maxlength' => 4,
                ],
            ])
            ->add('produit', EntityType::class, [
                'class' => Produit::class,
                'required' => false,
                'placeholder' => '',
                'constraints' => [new NotNull(message: 'Choisissez un produit.')],
                'choice_label' => function(Produit $produit) {
                    return sprintf('%s - %s', $produit->getCode(), $produit->getNom());
                },
                'choice_attr' => function (Produit $produit): array {
                    return [
                        'data-code' => $produit->getCode() ?? '',
                        'data-color' => $produit->getCouleur() ?? '',
                    ];
                },
                'query_builder' => function () {
                    return $this->produitRepository->createQueryBuilder('p')
                        ->andWhere('p.actif = :actif')
                        ->setParameter('actif', true)
                        ->orderBy('p.code', 'ASC');
                },
            ])
            ->add('contenant', EntityType::class, [
                'class' => Contenant::class,
                'required' => false,
                'placeholder' => '',
                'query_builder' => fn (EntityRepository $er) => $er->createQueryBuilder('c')
                    ->andWhere('c.actif = true')
                    ->orderBy('c.nom', 'ASC')
                    ->addOrderBy('c.volumeEau', 'ASC'),
                'choice_label' => function(Contenant $contenant) {
                    return sprintf('%s - %s', $contenant->getNom(), $contenant->getVolumeEau());
                },
                'choice_attr' => function (Contenant $contenant): array {
                    return [
                        'data-id' => (string) ($contenant->getId() ?? ''),
                        'data-volume' => $contenant->getVolumeEau() !== null ? (string) $contenant->getVolumeEau() : '',
                        'data-unit' => $contenant->getUniteVolume()?->getNom() ?? '',
                    ];
                },
            ])
            ->add('uniteVolume', EntityType::class, [
                'class' => UniteVolume::class,
                'required' => false,
                'placeholder' => '',
                'choice_label' => 'nom',
                'choice_attr' => function (UniteVolume $uniteVolume): array {
                    return [
                        'data-unit' => $uniteVolume->getNom() ?? '',
                    ];
                },
            ])
            ->add('moyenDosage', EntityType::class, [
                'class' => MoyenDosage::class,
                'required' => false,
                'placeholder' => '',
                'query_builder' => fn (EntityRepository $er) => $er->createQueryBuilder('m')
                    ->andWhere('m.actif = true')
                    ->orderBy('m.code', 'ASC'),
                'choice_label' => 'nom',
                'choice_attr' => function (MoyenDosage $moyenDosage): array {
                    return [
                        'data-id' => (string) ($moyenDosage->getId() ?? ''),
                        'data-code' => $moyenDosage->getCode() ?? '',
                    ];
                },
            ])
            ->add('tempsContact', EntityType::class, [
                'class' => TempsContact::class,
                'required' => false,
                'placeholder' => '',
                // Temps de contact désactivés : plus proposés
                'query_builder' => fn (EntityRepository $er) => $er->createQueryBuilder('t')
                    ->andWhere('t.actif = true')
                    ->orderBy('t.tempsContact', 'ASC'),
                'choice_attr' => function (TempsContact $tempsContact): array {
                    return [
                        'data-id' => (string) ($tempsContact->getId() ?? ''),
                    ];
                },
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MeoProduit::class,
            // Sans ces informations, la case produit des fiches d'intervention serait incomplète.
            'constraints' => [new Callback(static function (MeoProduit $meo, ExecutionContextInterface $contexte): void {
                if ($manques = $meo->getManques()) {
                    $contexte->addViolation('Il manque '.implode(', ', $manques).' : ces informations sont affichées sur les fiches d\'intervention.');
                }
            })],
        ]);
    }
}
