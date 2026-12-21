<?php

namespace App\Form;

use App\Entity\Contenant;
use App\Entity\UniteVolume;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Service\ImageImport;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class ContenantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('volumeEau')
        ;

        if ($options['picto_upload_mode']) {
            $builder->add('pictoFile', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Picto (image nette, 1000 px conseillé)',
                'attr' => [
                    'accept' => ImageImport::ACCEPT_HTML,
                ],
                'constraints' => [
                    new File([
                        'maxSize' => '10M',
                        'mimeTypes' => ImageImport::TYPES_ACCEPTES,
                        'mimeTypesMessage' => ImageImport::MESSAGE_TYPE,
                    ]),
                ],
            ]);
        } else {
            $builder->add('picto');
        }

        $builder->add('uniteVolume', EntityType::class, [
            'class' => UniteVolume::class,
            'choice_label' => 'nom',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contenant::class,
            'picto_upload_mode' => false,
        ]);
    }
}
