<?php

namespace App\Form;

use App\Entity\Magnet;
use App\Entity\TypeNecessaire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire d'un modèle de magnet. « Pour » est une seule liste (un choix par ligne) :
 * chaque type de nécessaire, tous les nécessaires, les produits, les clients.
 * Elle remplit cible + typeNecessaire du magnet.
 */
class MagnetType extends AbstractType
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choix = [];
        $typesConsommable = [];
        foreach ($this->em->getRepository(TypeNecessaire::class)->findBy([], ['id' => 'ASC']) as $type) {
            $choix[(string) $type->getNom()] = Magnet::CIBLE_NECESSAIRE.':'.$type->getId();
            if (in_array(mb_strtolower((string) $type->getNom()), ['consommable', 'consommables'], true)) {
                $typesConsommable[] = Magnet::CIBLE_NECESSAIRE.':'.$type->getId();
            }
        }
        $choix['Tous les nécessaires'] = Magnet::CIBLE_NECESSAIRE;
        $choix['Produits'] = Magnet::CIBLE_PRODUIT;
        $choix['MEO produit'] = Magnet::CIBLE_MEO;
        $choix['Clients'] = Magnet::CIBLE_CLIENT;
        $choix['Températures'] = Magnet::CIBLE_TEMPERATURE;

        $builder
            ->add('nom', null, ['label' => 'Nom du magnet'])
            ->add('hauteur', NumberType::class, [
                'label' => 'Hauteur (cm)',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => '0.5'],
            ])
            ->add('pour', ChoiceType::class, [
                'label' => 'Pour',
                'mapped' => false,
                'expanded' => true,
                'choices' => $choix,
                // Les textes « Référence client » et « Fournisseur » ne s'affichent que pour les consommables.
                'choice_attr' => fn ($valeur) => in_array($valeur, $typesConsommable, true) ? ['data-consommable' => '1'] : [],
            ])
            ->add('cases', CollectionType::class, [
                'entry_type' => MagnetCaseType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])
        ;

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {
            /** @var Magnet $magnet */
            $magnet = $event->getData();
            $valeur = $magnet->getCible() ?? Magnet::CIBLE_NECESSAIRE;
            if ($valeur === Magnet::CIBLE_NECESSAIRE && $magnet->getTypeNecessaire()) {
                $valeur .= ':'.$magnet->getTypeNecessaire()->getId();
            }
            $event->getForm()->get('pour')->setData($valeur);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            /** @var Magnet $magnet */
            $magnet = $event->getData();
            $valeur = (string) $event->getForm()->get('pour')->getData();
            [$cible, $typeId] = array_pad(explode(':', $valeur, 2), 2, null);
            $magnet->setCible($cible ?: Magnet::CIBLE_NECESSAIRE);
            $magnet->setTypeNecessaire($typeId ? $this->em->getRepository(TypeNecessaire::class)->find((int) $typeId) : null);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Magnet::class,
        ]);
    }
}
