<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Clients : activation / désactivation (même gestion que les contrats et les données de référence).
 */
final class Version20261215170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Client : colonnes actif et date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client DROP actif, DROP date_desactivation');
    }
}
