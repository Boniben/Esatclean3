<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Désactivation des types de zone et des types de support
 * (même logique que les moyens de dosage, actions, etc.).
 */
final class Version20261214160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Types de zone et de support : colonnes actif et date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE type_zone ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE type_support ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE type_zone DROP actif, DROP date_desactivation');
        $this->addSql('ALTER TABLE type_support DROP actif, DROP date_desactivation');
    }
}
