<?php

namespace App\Form;

use App\Entity\MagnetCase;
use App\Service\MagnetDonnees;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Une case de magnet : largeur, fond, et 3 textes (haut, milieu, bas) avec leur taille. */
class MagnetCaseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('position', HiddenType::class, ['attr' => ['class' => 'mg-position']])
            ->add('largeur', NumberType::class, [
                'label' => 'Largeur (cm)',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => '0.2', 'class' => 'mg-largeur'],
            ])
            ->add('fond', ChoiceType::class, [
                'label' => 'Fond',
                'required' => false,
                'placeholder' => 'Aucun',
                'choices' => MagnetDonnees::choixFonds(),
                'choice_attr' => fn ($code) => ['data-cibles' => MagnetDonnees::ciblesDe(MagnetDonnees::FONDS, (string) $code), 'data-libelles' => MagnetDonnees::libellesDe(MagnetDonnees::FONDS, (string) $code)],
                'attr' => ['class' => 'mg-donnee'],
            ]);

        foreach (['Haut' => 'Texte en haut', 'Milieu' => 'Texte au milieu', 'Bas' => 'Texte en bas'] as $place => $libelle) {
            $builder
                ->add('texte'.$place, ChoiceType::class, [
                    'label' => $libelle,
                    'required' => false,
                    'placeholder' => 'Aucun',
                    'choices' => MagnetDonnees::choixTextes(),
                    'choice_attr' => fn ($code) => [
                        'data-cibles' => MagnetDonnees::ciblesDe(MagnetDonnees::TEXTES, (string) $code),
                        'data-libelles' => MagnetDonnees::libellesDe(MagnetDonnees::TEXTES, (string) $code),
                        'data-consommable' => in_array($code, MagnetDonnees::TEXTES_CONSOMMABLE, true) ? '1' : null,
                    ],
                    'attr' => ['class' => 'mg-donnee'],
                ])
                ->add('taille'.$place, IntegerType::class, [
                    'label' => 'Taille (pt)',
                    'required' => false,
                    'attr' => ['min' => 4, 'max' => 200, 'placeholder' => 'auto', 'class' => 'mg-taille'],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MagnetCase::class,
        ]);
    }
}
