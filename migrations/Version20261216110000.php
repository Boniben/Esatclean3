<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Mots-clés de description des types de support, qui rangent la page « Ajouter des supports »
 * en blocs (partout, sol, structure, vitré, ameublement / ameublement sanitaire, objet).
 * Ne remplit QUE les descriptions vides : une description déjà saisie n'est pas touchée.
 */
final class Version20261216110000 extends AbstractMigration
{
    private const MOTS = [
        'partout'               => ['mur', 'plafond', 'point contact'],
        'sol'                   => ['sol', 'sol carrelé', 'sol bois', 'sol thermoplastique', 'sol béton', 'tapis'],
        'structure'             => ['faïence', 'plinthe', 'radiateur', 'claustra'],
        'surface vitrée'        => ['vitrine', 'fenêtre', 'fenêtre hauteur', 'miroir'],
        'ameublement'           => ['bureau', 'chaise tissu', 'chaise non-tissu', 'étagère', 'armoire haute', 'armoire basse', 'table', 'rideau'],
        'ameublement sanitaire' => ['urinoire', 'douche', 'toilette', 'évier', 'lavabo', 'baignoire', 'distributeur', 'dévidoir'],
        'objet'                 => ['vaisselle', 'électroménager', 'numérique', 'fontaine', 'extincteur', 'poubelle', 'plante'],
    ];

    public function getDescription(): string
    {
        return 'Types de support : mots-clés de description pour les blocs de la page Ajouter des supports';
    }

    public function up(Schema $schema): void
    {
        foreach (self::MOTS as $description => $noms) {
            $this->addSql(
                'UPDATE type_support SET description = ? WHERE (description IS NULL OR description = \'\') AND nom IN (?)',
                [$description, $noms],
                [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::STRING]
            );
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::MOTS as $description => $noms) {
            $this->addSql(
                'UPDATE type_support SET description = NULL WHERE description = ? AND nom IN (?)',
                [$description, $noms],
                [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::STRING]
            );
        }
    }
}
