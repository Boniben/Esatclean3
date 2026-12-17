<?php

namespace App\Form;

use App\Entity\Actions;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Repository\MeoProduitRepository;
use App\Repository\TypeNecessaireRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ActionsType extends AbstractType
{
    public function __construct(
        private TypeNecessaireRepository $typeNecessaireRepository,
        private MeoProduitRepository $meoProduitRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('meo_produit', EntityType::class, [
                'class' => MeoProduit::class,
                'choice_label' => function (MeoProduit $meoProduit) {
                    $label = 'ID: ' . $meoProduit->getId();
                    if ($meoProduit->getProduit()) {
                        $label .= ' - ' . $meoProduit->getProduit()->getNom() . ' (' . $meoProduit->getProduit()->getCode() . ')';
                    }
                    if ($meoProduit->getContenant()) {
                        $label .= ' - Contenant: ' . $meoProduit->getContenant()->getId();
                    }
                    return $label;
                },
                'label' => 'MEO produit',
                'error_bubbling' => true,
            ])
            ->add('necessaire', EntityType::class, [
                'class' => Necessaire::class,
                'choice_label' => function (Necessaire $necessaire) {
                    return $necessaire->getCode() . ' - ' . $necessaire->getNom();
                },
                // Le type sert à l'écran « carte » pour retrouver les cases d'une zone
                'choice_attr' => fn (Necessaire $n) => ['data-type' => (string) $n->getTypeNecessaire()?->getId()],
                'multiple' => true,
                'expanded' => true,
                'label' => false,
                'error_bubbling' => true,
            ])
            ->addEventListener(FormEvents::SUBMIT, [$this, 'preremplirFacultatifs'])
            ->addEventListener(FormEvents::POST_SUBMIT, [$this, 'verifierRegles'])
        ;
    }

    /**
     * Types facultatifs laissés vides (matériel, réutilisable, accessoire,
     * consommable) → leur élément « 00 » ; produit vide → « Pas de produit » (P.00).
     * Les types obligatoires (Tâche, Support) ne sont jamais préremplis.
     */
    public function preremplirFacultatifs(FormEvent $event): void
    {
        /** @var Actions $action */
        $action = $event->getData();

        $typesPresents = [];
        foreach ($action->getNecessaire() as $nec) {
            $typesPresents[$nec->getTypeNecessaire()?->getId()] = true;
        }
        foreach ($this->typeNecessaireRepository->findAll() as $type) {
            if ($type->isObligatoire() || isset($typesPresents[$type->getId()])) {
                continue;
            }
            foreach ($type->getNecessaires() as $nec) {
                if (str_ends_with((string) $nec->getCode(), '.00') && $nec->isActif()) {
                    $action->addNecessaire($nec);
                    break;
                }
            }
        }

        if (!$action->getMeoProduit()) {
            foreach ($this->meoProduitRepository->findBy(['actif' => true]) as $meo) {
                if ($meo->getProduit()?->getCode() === 'P.00') {
                    $action->setMeoProduit($meo);
                    break;
                }
            }
        }
    }

    /**
     * Règles de gestion d'une action, vérifiées à l'enregistrement :
     *  - les types obligatoires (type_necessaire.obligatoire : Tâche, Support) sont renseignés ;
     *  - un seul nécessaire par type ;
     *  - seuls des éléments actifs (nécessaires et mise en œuvre produit).
     */
    public function verifierRegles(FormEvent $event): void
    {
        $form = $event->getForm();
        /** @var Actions $action */
        $action = $event->getData();

        $parType = [];
        foreach ($action->getNecessaire() as $nec) {
            $type = $nec->getTypeNecessaire();
            if (!$type) {
                continue;
            }
            $parType[$type->getId()][] = $nec;
            if (!$nec->isActif()) {
                $form->addError(new FormError(sprintf('« %s » (%s) est désactivé : choisissez un autre élément « %s ».', $nec->getNom(), $nec->getCode(), $type->getNom())));
            }
        }

        foreach ($this->typeNecessaireRepository->findAll() as $type) {
            $nb = count($parType[$type->getId()] ?? []);
            if ($type->isObligatoire() && $nb === 0) {
                $form->addError(new FormError(sprintf('« %s » est obligatoire.', $type->getNom())));
            }
            if ($nb > 1) {
                $form->addError(new FormError(sprintf('Un seul élément « %s » par action.', $type->getNom())));
            }
        }

        $meo = $action->getMeoProduit();
        if ($meo && !$meo->isActif()) {
            $form->addError(new FormError('La MEO produit choisie est désactivée : choisissez-en une autre.'));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Actions::class,
        ]);
    }
}
