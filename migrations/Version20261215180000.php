<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sites client : activation / désactivation (même gestion que les clients et les contrats).
 */
final class Version20261215180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SitesClient : colonnes actif et date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sites_client ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sites_client DROP actif, DROP date_desactivation');
    }
}
