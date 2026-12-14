<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Archivage des supports : un support retiré d'une zone alors qu'il est
 * utilisé dans des fiches est désactivé au lieu d'être supprimé.
 */
final class Version20261214150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supports : colonnes actif et date_archivage';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE support_client ADD actif TINYINT DEFAULT 1 NOT NULL, ADD date_archivage DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE support_client DROP actif, DROP date_archivage');
    }
}
