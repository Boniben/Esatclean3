<?php

namespace App\Form;

use App\Entity\Fournisseur;
use App\Entity\Necessaire;
use App\Entity\SousConsommable;
use App\Entity\TypeNecessaire;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Service\ImageImport;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class NecessaireType extends AbstractType
{
    use ConditionnementChampsTrait;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Ordre de saisie : 1) type (cases cliquables) 2) code pré-rempli 3) nom et picto
            ->add('type_necessaire', EntityType::class, [
                'class' => TypeNecessaire::class,
                'choice_label' => 'nom',
                'label' => 'Type',
                'expanded' => true,
                'query_builder' => fn ($r) => $r->createQueryBuilder('t')->orderBy('t.id', 'ASC'),
            ])
            ->add('code', null, ['label' => 'Code'])
            ->add('nom')
            // Seulement pour une tâche : la rend sélectionnable comme action chimique d'un produit.
            ->add('actionChimique', CheckboxType::class, [
                'required' => false,
                'label' => 'Action chimique (sélectionnable dans les produits)',
            ])
            // Seulement pour un matériel : mécanisé ou non.
            ->add('mecanise', CheckboxType::class, [
                'required' => false,
                'label' => 'Matériel mécanisé',
            ])
            // Seulement pour un consommable : référence client et fournisseur.
            ->add('referenceClient', TextType::class, [
                'required' => false,
                'label' => 'Référence client',
                'attr' => ['maxlength' => 25],
            ])
            ->add('fournisseur', EntityType::class, [
                'class' => Fournisseur::class,
                'choice_label' => 'nom',
                'required' => false,
                'placeholder' => '— Aucun fournisseur —',
                'label' => 'Fournisseur',
                // Fournisseurs actifs, plus celui déjà choisi s'il a été désactivé depuis.
                'query_builder' => function ($r) use ($options) {
                    $qb = $r->createQueryBuilder('f')->where('f.actif = true')->orderBy('f.nom', 'ASC');
                    $actuel = ($options['data'] ?? null)?->getFournisseur();
                    if ($actuel && $actuel->getId()) {
                        $qb->orWhere('f.id = :actuel')->setParameter('actuel', $actuel->getId());
                    }

                    return $qb;
                },
            ])
            // Seulement pour un consommable : ses déclinaisons (tailles…).
            ->add('sousConsommables', CollectionType::class, [
                'entry_type' => SousConsommableType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
                'prototype_data' => new SousConsommable(),
            ])
            // Texte de la fiche du lexique (tous les types).
            ->add('precisions', TextareaType::class, [
                'required' => false,
                'label' => 'Texte de la fiche du lexique',
            ])
            // Les actions qui utilisent ce nécessaire se choisissent depuis la fiche de l'action.
            ->add('pictoFile', FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Picto (image nette, 1000 px conseillé)',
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

        // Seulement pour un consommable : contenance, emballage et quantité par colis.
        $this->ajouterConditionnement($builder);

        // Une case cochée sur un type qui ne la concerne pas n'a pas de sens : on la remet à non.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $necessaire = $event->getData();
            if ($necessaire instanceof Necessaire && !$necessaire->isTache()) {
                $necessaire->setActionChimique(false);
            }
            if ($necessaire instanceof Necessaire && !$necessaire->isMateriel()) {
                $necessaire->setMecanise(false);
            }
            // Avec des sous-consommables, tout cela se saisit sur chacun d'eux.
            if ($necessaire instanceof Necessaire && (!$necessaire->isConsommable() || $necessaire->getSousConsommablesActifs())) {
                $necessaire->setReferenceClient(null);
                $necessaire->setFournisseur(null);
                $necessaire->viderConditionnement();
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Necessaire::class,
        ]);
    }
}
