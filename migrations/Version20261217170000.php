<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Temps de contact facultatif sur un produit (produit.temps_contact_id). */
final class Version20261217170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produit : temps de contact facultatif';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD temps_contact_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE produit ADD CONSTRAINT FK_29A5EC27AB3FFB8F FOREIGN KEY (temps_contact_id) REFERENCES temps_contact (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_29A5EC27AB3FFB8F ON produit (temps_contact_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit DROP FOREIGN KEY FK_29A5EC27AB3FFB8F');
        $this->addSql('DROP INDEX IDX_29A5EC27AB3FFB8F ON produit');
        $this->addSql('ALTER TABLE produit DROP temps_contact_id');
    }
}
