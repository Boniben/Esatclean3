<?php

namespace App\Form;

use App\Entity\Magnet;
use App\Entity\TypeNecessaire;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MagnetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', null, ['label' => 'Nom du magnet'])
            ->add('hauteur', NumberType::class, [
                'label' => 'Hauteur (cm)',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => '0.5', 'id' => 'mg-hauteur'],
            ])
            ->add('cible', ChoiceType::class, [
                'label' => 'Pour',
                'expanded' => true,
                'choices' => ['Les nécessaires' => Magnet::CIBLE_NECESSAIRE, 'Les produits' => Magnet::CIBLE_PRODUIT, 'Les clients' => Magnet::CIBLE_CLIENT],
            ])
            ->add('typeNecessaire', EntityType::class, [
                'class' => TypeNecessaire::class,
                'choice_label' => 'nom',
                'label' => 'Type de nécessaire',
                'required' => false,
                'placeholder' => 'Tous les types',
            ])
            ->add('cases', CollectionType::class, [
                'entry_type' => MagnetCaseType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Magnet::class,
        ]);
    }
}
