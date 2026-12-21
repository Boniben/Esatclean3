<?php

namespace App\Form;

use App\Entity\Necessaire;
use App\Entity\TypeNecessaire;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class NecessaireType extends AbstractType
{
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

        // Une case cochée sur un type qui ne la concerne pas n'a pas de sens : on la remet à non.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $necessaire = $event->getData();
            if ($necessaire instanceof Necessaire && !$necessaire->isTache()) {
                $necessaire->setActionChimique(false);
            }
            if ($necessaire instanceof Necessaire && !$necessaire->isMateriel()) {
                $necessaire->setMecanise(false);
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
