<?php

namespace App\Form;

use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/** Champs de App\Entity\Traits\ConditionnementTrait, affichés par _partials/conditionnement_champs.html.twig. */
trait ConditionnementChampsTrait
{
    private function ajouterConditionnement(FormBuilderInterface $builder): void
    {
        $builder
            ->add('contenance', TextType::class, [
                'required' => false,
                'label' => 'Contenance',
                'invalid_message' => 'La contenance doit être un nombre (ex. 750 ou 2,5).',
                'attr' => ['inputmode' => 'decimal', 'maxlength' => 10, 'placeholder' => 'ex. 750', 'data-sc-reprise' => 'contenance'],
            ])
            ->add('contenanceUnite', ChoiceType::class, [
                'required' => false,
                'label' => 'Unité',
                'placeholder' => '—',
                'choices' => ['L' => 'L', 'mL' => 'mL', 'kg' => 'kg', 'g' => 'g', 'unités' => 'unités'],
                'attr' => ['data-sc-reprise' => 'unite'],
            ])
            ->add('emballage', TextType::class, [
                'required' => false,
                'label' => 'Emballage',
                'attr' => ['maxlength' => 30, 'placeholder' => 'ex. bidon', 'list' => 'emballages', 'data-sc-reprise' => 'emballage'],
            ])
            ->add('quantiteColis', IntegerType::class, [
                'required' => false,
                'label' => 'Quantité par colis',
                'invalid_message' => 'La quantité par colis doit être un nombre entier.',
                'attr' => ['min' => 1, 'placeholder' => 'ex. 6', 'data-sc-reprise' => 'quantite'],
            ])
        ;

        // « 2,5 » ou « 2.5 » acceptés, affiché à la française.
        $builder->get('contenance')->addModelTransformer(new CallbackTransformer(
            fn (?string $v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ','),
            function (?string $saisie) {
                $saisie = str_replace([',', ' ', "\u{a0}", "\u{202f}"], ['.', '', '', ''], trim((string) $saisie));
                if ($saisie === '') {
                    return null;
                }
                if (!is_numeric($saisie)) {
                    throw new TransformationFailedException('Contenance invalide');
                }

                return $saisie;
            }
        ));
    }
}
