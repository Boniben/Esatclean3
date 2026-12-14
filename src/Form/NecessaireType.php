<?php

namespace App\Form;

use App\Entity\Necessaire;
use App\Entity\TypeNecessaire;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class NecessaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('code', null, ['help' => 'Le picto est enregistré sous ce code (ex. ACC.01.png).', 'help_attr' => ['class' => 'text-muted text-sm']])
            ->add('type_necessaire', EntityType::class, [
                'class' => TypeNecessaire::class,
                'choice_label' => 'nom',
                'label' => 'Type',
                'placeholder' => 'Sélectionner un type',
            ])
            // Les actions qui utilisent ce nécessaire se choisissent depuis la fiche de l'action.
            ->add('pictoFile', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Picto (format png)',
                'attr' => ['accept' => '.png,image/png'],
                'constraints' => [
                    new File([
                        'mimeTypes' => ['image/png'],
                        'mimeTypesMessage' => 'Le fichier doit etre au format PNG.',
                    ]),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Necessaire::class,
        ]);
    }
}
