<?php

namespace App\Form;

use App\Entity\TypeSupport;
use App\Service\ImageImport;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;

class TypeSupportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('description')
            ->add('unite', ChoiceType::class, [
                'label' => 'Se compte en',
                'choices' => ['nombre' => TypeSupport::UNITE_NOMBRE, 'm²' => TypeSupport::UNITE_SURFACE],
            ])
            ->add('pictoFile', FileType::class, [
                'label' => 'Pictogramme (image nette, 1000 px conseillé)',
                'mapped' => false,
                'attr' => ['accept' => ImageImport::ACCEPT_HTML],
                'required' => false,
                'constraints' => [
                    new Image([
                        'maxSize' => '10M',
                        'mimeTypes' => ImageImport::TYPES_ACCEPTES,
                        'mimeTypesMessage' => ImageImport::MESSAGE_TYPE,
                    ]),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TypeSupport::class,
        ]);
    }
}
