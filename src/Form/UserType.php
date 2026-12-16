<?php

namespace App\Form;

use App\Entity\Redacteur;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Formulaire de gestion d'un accès (créateur de fiches ou administrateur),
 * avec création ou rattachement du rédacteur sur le même écran.
 */
class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEdit = $options['is_edit'];
        /** @var User|null $user */
        $user = $builder->getData();
        $userId = $user?->getId();

        $builder
            ->add('identifiant', TextType::class, [
                'label' => 'Identifiant de connexion',
                'attr'  => ['placeholder' => 'ex. jdupont', 'autocomplete' => 'off', 'autocapitalize' => 'none'],
                'help'  => 'Sans espace ni accent : lettres, chiffres, point, tiret.',
            ])
            ->add('roles', ChoiceType::class, [
                'label'    => 'Rôle',
                'choices'  => [
                    'Créateur de fiches (crée et modifie les fiches, zones, supports)' => User::ROLE_MONITEUR,
                    'Administrateur (toutes permissions)' => User::ROLE_ADMIN,
                ],
                'expanded' => true,
                'multiple' => false,
            ])
            ->add('actif', CheckboxType::class, [
                'label'    => 'Accès actif (décocher pour empêcher la connexion)',
                'required' => false,
            ])
            ->add('redacteur', EntityType::class, [
                'class'         => Redacteur::class,
                'choice_label'  => 'initial',
                'label'         => 'Rédacteur existant',
                'placeholder'   => '— Aucun —',
                'required'      => false,
                'help'          => 'Initiales qui signeront les fiches de ce compte.',
                // Seulement les rédacteurs libres (ou celui déjà relié à ce compte)
                'query_builder' => function (EntityRepository $er) use ($userId) {
                    // (les rédacteurs désactivés ne sont plus proposés)
                    $qb = $er->createQueryBuilder('r')
                        ->leftJoin('r.user', 'u')
                        ->where('u.id IS NULL AND r.actif = true')
                        ->orderBy('r.initial', 'ASC');
                    if ($userId) {
                        $qb->orWhere('u.id = :uid')->setParameter('uid', $userId);
                    }

                    return $qb;
                },
            ])
            ->add('nouvellesInitiales', TextType::class, [
                'label'       => '… ou créer un nouveau rédacteur',
                'mapped'      => false,
                'required'    => false,
                'attr'        => ['placeholder' => 'ex. JD', 'maxlength' => 50],
                'help'        => 'Si rempli, un rédacteur est créé avec ces initiales et relié au compte.',
                'constraints' => [new Length(['max' => 50])],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type'            => PasswordType::class,
                'mapped'          => false,
                'required'        => !$isEdit,
                'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
                'first_options'   => [
                    'label' => $isEdit ? 'Nouveau mot de passe (laisser vide pour conserver)' : 'Mot de passe',
                    'attr'  => ['autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => $isEdit ? 'Confirmer le nouveau mot de passe' : 'Confirmer le mot de passe',
                    'attr'  => ['autocomplete' => 'new-password'],
                ],
                'constraints' => array_merge(
                    $isEdit ? [] : [new NotBlank(['message' => 'Le mot de passe est obligatoire à la création.'])],
                    [new Length(['min' => 6, 'minMessage' => 'Au moins 6 caractères.', 'max' => 4096])]
                ),
            ]);

        // Un seul rôle choisi dans le formulaire <-> tableau de rôles dans l'entité
        $builder->get('roles')->addModelTransformer(new CallbackTransformer(
            fn (?array $roles) => in_array(User::ROLE_ADMIN, $roles ?? [], true) ? User::ROLE_ADMIN : User::ROLE_MONITEUR,
            fn (?string $role) => [$role ?: User::ROLE_MONITEUR]
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_edit'    => false,
        ]);
        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
