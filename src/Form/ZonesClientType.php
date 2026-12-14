<?php

namespace App\Form;

use App\Entity\SitesClient;
use App\Entity\TypeZone;
use App\Entity\ZonesClient;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ZonesClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('typeZone', EntityType::class, [
                // Seuls les types actifs sont proposés (+ le type actuel d'un élément existant)
                'query_builder' => function (EntityRepository $er) use ($options) {
                    $current = ($options['data'] ?? null)?->getTypeZone()?->getId();
                    $qb = $er->createQueryBuilder('t')->orderBy('t.nom', 'ASC');
                    return $current
                        ? $qb->where('t.actif = true OR t.id = :current')->setParameter('current', $current)
                        : $qb->where('t.actif = true');
                },
                'class' => TypeZone::class,
                'choice_label' => 'nom',
                'required' => false,
                'placeholder' => '— Choisir un type de zone —',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ZonesClient::class,
        ]);
    }
}
