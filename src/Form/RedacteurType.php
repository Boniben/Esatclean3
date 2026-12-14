<?php

namespace App\Form;

use App\Entity\Redacteur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RedacteurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('initial', TextType::class, [
                'label' => 'Initiales',
                'attr'  => ['placeholder' => 'ex. JD', 'maxlength' => 50, 'style' => 'text-transform:uppercase;'],
                'help'  => 'Initiales qui apparaîtront sur les fiches d\'intervention.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Redacteur::class,
        ]);
    }
}
