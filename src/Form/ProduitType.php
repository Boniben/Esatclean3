<?php

namespace App\Form;

use App\Entity\Necessaire;
use App\Entity\Fournisseur;
use App\Entity\SousProduit;
use App\Entity\SurfaceApplication;
use App\Entity\TempsContact;
use App\Entity\Produit;
use App\Entity\Temperature;
use App\Repository\NecessaireRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Service\ImageImport;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class ProduitType extends AbstractType
{
    use ConditionnementChampsTrait;

    public function __construct(private NecessaireRepository $necessaires)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('couleur')
            ->add('code')
            ->add('referenceClient', TextType::class, [
                'label' => 'Référence client',
                'required' => false,
                'attr' => ['maxlength' => 25, 'placeholder' => 'Facultatif'],
            ])
            ->add('ph', TextType::class, [
                'label' => 'pH',
                'required' => false,
                'invalid_message' => 'Le pH doit être un nombre (ex. 7,5).',
                'attr' => ['placeholder' => 'Facultatif, ex. 7,5', 'inputmode' => 'decimal', 'maxlength' => 6],
            ])
            ->add('surfaceApplication', EntityType::class, [
                'class' => SurfaceApplication::class,
                'label' => 'Surface d\'application préférentielle',
                'required' => false,
                'placeholder' => 'Aucune',
                'expanded' => true,
                'choice_label' => 'nom',
                'choice_attr' => fn (?SurfaceApplication $s) => $s ? ['data-couleur' => $s->getCouleur() ?? ''] : [],
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('s')
                    ->andWhere('s.actif = true')->orderBy('s.nom', 'ASC'),
            ])
            ->add('tempsContact', EntityType::class, [
                'class' => TempsContact::class,
                'label' => 'Temps de contact',
                'required' => false,
                'placeholder' => 'Aucun',
                'expanded' => true,
                'choice_label' => fn (TempsContact $t) => $t->getTempsContact().' min',
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('t')
                    ->andWhere('t.actif = true')->orderBy('t.tempsContact', 'ASC'),
            ])
            ->add('fournisseurs', EntityType::class, [
                'class' => Fournisseur::class,
                'label' => 'Fournisseurs (3 maximum)',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'choice_label' => 'nom',
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('f')
                    ->andWhere('f.actif = true')->orderBy('f.nom', 'ASC'),
            ])
            ->add('precisionsUtilisation', TextareaType::class, [
                'label' => 'Précisions d\'utilisation',
                'required' => false,
                'attr' => ['maxlength' => 500, 'rows' => 3, 'placeholder' => 'Facultatif, environ 3 lignes'],
            ])
            ->add('photoFile', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Photo (image nette, 1000 px conseillé)',
                'attr' => ['accept' => ImageImport::ACCEPT_HTML],
                'constraints' => [
                    new File([
                        'maxSize' => '10M',
                        'mimeTypes' => ImageImport::TYPES_ACCEPTES,
                        'mimeTypesMessage' => ImageImport::MESSAGE_TYPE,
                    ]),
                ],
            ])
            ->add('retirerPhoto', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Retirer la photo',
            ])
            // Seules les données actives sont proposées (comme partout ailleurs).
            // Actions chimiques = tâches (nécessaires) cochées « action chimique », actives.
            ->add('actionsChimiques', EntityType::class, [
                'class' => Necessaire::class,
                'label' => 'Actions chimiques',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'choice_label' => 'nom',
                'choices' => $this->necessaires->findActionsChimiquesActives(),
            ])
            ->add('temperatures', EntityType::class, [
                'class' => Temperature::class,
                'label' => 'Températures',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'choice_label' => 'nom',
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('t')
                    ->andWhere('t.actif = true')->orderBy('t.id', 'ASC'),
            ])
        ;

        $this->ajouterConditionnement($builder);
        // Déclinaisons vendues par les fournisseurs (contenances…).
        $builder->add('sousProduits', CollectionType::class, [
            'entry_type' => SousProduitType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'label' => false,
            'prototype_data' => new SousProduit(),
        ]);

        // Avec des sous-produits, la référence, le fournisseur et le conditionnement se saisissent sur chacun d'eux.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $produit = $event->getData();
            if ($produit instanceof Produit && $produit->getSousProduitsActifs()) {
                $produit->setReferenceClient(null);
                $produit->viderConditionnement();
                foreach ($produit->getFournisseurs()->toArray() as $fournisseur) {
                    $produit->removeFournisseur($fournisseur);
                }
            }
        });

        // pH affiché à la française (9,5) ; « 9,5 » ou « 9.5 » acceptés à la saisie.
        $builder->get('ph')->addModelTransformer(new CallbackTransformer(
            fn (?string $ph) => $ph === null ? '' : rtrim(rtrim(number_format((float) $ph, 2, ',', ''), '0'), ','),
            function (?string $saisie) {
                $saisie = str_replace([',', ' '], ['.', ''], trim((string) $saisie));
                if ($saisie === '') {
                    return null;
                }
                if (!is_numeric($saisie)) {
                    throw new TransformationFailedException('pH invalide');
                }

                return $saisie;
            }
        ));

        // pH saisi à la française (7,5) ou à l'anglaise (7.5).
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $data = $event->getData();
            if (is_array($data) && isset($data['ph']) && is_string($data['ph'])) {
                $data['ph'] = str_replace([',', ' '], ['.', ''], trim($data['ph']));
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Produit::class,
        ]);
    }
}
