<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Contrats : activation / désactivation (même gestion que les données de référence).
 */
final class Version20261215160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Contrat : colonnes actif et date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contrat ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contrat DROP actif, DROP date_desactivation');
    }
}
