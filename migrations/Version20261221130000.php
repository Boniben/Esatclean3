<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Consommables : référence client (25 caractères) et fournisseur (table fournisseur), facultatifs.
 */
final class Version20261221130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'necessaire.reference_client + necessaire.fournisseur_id (consommables)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE necessaire ADD reference_client VARCHAR(25) DEFAULT NULL, ADD fournisseur_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE necessaire ADD CONSTRAINT FK_6A33575E670C757F FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_6A33575E670C757F ON necessaire (fournisseur_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE necessaire DROP FOREIGN KEY FK_6A33575E670C757F');
        $this->addSql('DROP INDEX IDX_6A33575E670C757F ON necessaire');
        $this->addSql('ALTER TABLE necessaire DROP reference_client, DROP fournisseur_id');
    }
}
