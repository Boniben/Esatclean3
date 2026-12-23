<?php

namespace App\Form;

use App\Entity\Contrat;
use App\Entity\ContratDocument;
use App\Entity\SitesClient;
use App\Service\ContratStockage;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class ContratType extends AbstractType
{
    public function __construct(private ContratStockage $stockage)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('numero', null, [
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(message: 'Indique le numéro du contrat.'),
                    new Length(max: 50, maxMessage: 'Le numéro ne peut pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('sitesClient', EntityType::class, [
                'class' => SitesClient::class,
                'choice_label' => 'nom',
            ])
        ;

        if ($options['avec_documents']) {
            $this->ajouterDocuments($builder);
        }
    }

    /** Un champ fichier facultatif par type de document (« document_signe », « document_word »), traité par le contrôleur. */
    private function ajouterDocuments(FormBuilderInterface $builder): void
    {
        foreach (ContratDocument::TYPES as $type => $infos) {
            $builder->add('document_' . $type, FileType::class, [
                'mapped' => false,
                'required' => false,
                'label' => sprintf('%s %s (%s)', $infos['icone'], $infos['titre'], $infos['format']),
                'help' => sprintf('Facultatif, peut être déposé plus tard. %s. %d Mo maximum.', $infos['pour'], floor(UploadedFile::getMaxFilesize() / 1048576)),
                'help_attr' => ['class' => 'text-muted text-sm'],
                'attr' => ['accept' => '.' . implode(',.', $infos['extensions'])],
                'constraints' => [
                    // Un envoi raté ou trop lourd est déjà signalé par FileType.
                    new Callback(function (?UploadedFile $fichier, ExecutionContextInterface $context) use ($type): void {
                        if ($fichier?->isValid() && $erreur = $this->stockage->erreur($fichier, $type)) {
                            $context->addViolation($erreur);
                        }
                    }),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contrat::class,
            // À la création : déposer aussi le contrat signé (PDF) et le contrat non signé (Word).
            'avec_documents' => false,
        ]);
        $resolver->setAllowedTypes('avec_documents', 'bool');
    }
}