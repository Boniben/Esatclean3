<?php

namespace App\Form;

use App\Entity\Fournisseur;
use App\Entity\Declinaison;
use App\Service\ImageImport;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

/** Une ligne « sous-consommable » ou « sous-produit » du formulaire de son article. */
abstract class DeclinaisonType extends AbstractType
{
    use ConditionnementChampsTrait;

    /** @return class-string<Declinaison> */
    abstract protected function classe(): string;

    abstract protected function exempleNom(): string;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->ajouterConditionnement($builder);
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['maxlength' => 100, 'placeholder' => $this->exempleNom()],
            ])
            ->add('referenceClient', TextType::class, [
                'required' => false,
                'label' => 'Référence client',
                'attr' => ['maxlength' => 25, 'placeholder' => '25 caractères maximum'],
            ])
            ->add('fournisseur', EntityType::class, [
                'class' => Fournisseur::class,
                'choice_label' => fn (Fournisseur $f) => $f->getNom().($f->isActif() ? '' : ' (désactivé)'),
                'required' => false,
                'placeholder' => '— Aucun fournisseur —',
                'label' => 'Fournisseur',
                // Fournisseurs actifs, plus ceux déjà choisis sur une déclinaison et désactivés depuis.
                'query_builder' => fn ($r) => $r->createQueryBuilder('f')
                    ->where('f.actif = true OR f.id IN (SELECT IDENTITY(s.fournisseur) FROM '.$this->classe().' s WHERE s.fournisseur IS NOT NULL)')
                    ->orderBy('f.nom', 'ASC'),
            ])
            ->add('actif', CheckboxType::class, [
                'required' => false,
                'label' => 'Actif',
            ])
            ->add('pictoFile', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Picto',
                'attr' => ['accept' => ImageImport::ACCEPT_HTML],
                'constraints' => [
                    new File([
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
            'data_class' => $this->classe(),
        ]);
    }
}
