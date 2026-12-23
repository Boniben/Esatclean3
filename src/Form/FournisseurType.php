<?php

namespace App\Form;

use App\Entity\Fournisseur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class FournisseurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', null, ['label' => 'Nom'])
            ->add('telephone', TextType::class, ['label' => 'Téléphone d\'accueil', 'required' => false])
            ->add('adresse', TextareaType::class, ['label' => 'Adresse', 'required' => false, 'attr' => ['rows' => 3]])
            ->add('contactNom', TextType::class, ['label' => 'Nom', 'required' => false, 'attr' => ['placeholder' => 'ex. M. Prénom NOM']])
            ->add('contactFonction', TextType::class, ['label' => 'Fonction', 'required' => false, 'attr' => ['placeholder' => 'ex. Commercial']])
            ->add('contactTelephone', TextType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('email1', EmailType::class, ['label' => 'Email 1', 'required' => false])
            ->add('email2', EmailType::class, ['label' => 'Email 2', 'required' => false])
            ->add('email3', EmailType::class, ['label' => 'Email 3', 'required' => false])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Fournisseur::class,
        ]);
    }
}
