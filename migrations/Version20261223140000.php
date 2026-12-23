<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Documents des contrats : une ligne par fichier déposé (contrat signé PDF, contrat non signé Word).
 */
final class Version20261223140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table contrat_document (contrat signé PDF et contrat non signé Word)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE contrat_document (id INT AUTO_INCREMENT NOT NULL, contrat_id INT NOT NULL, type VARCHAR(10) NOT NULL, fichier VARCHAR(120) NOT NULL, nom_origine VARCHAR(255) NOT NULL, depose_par VARCHAR(50) DEFAULT NULL, date_depot DATETIME NOT NULL, INDEX IDX_61A6902C1823061F (contrat_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE contrat_document ADD CONSTRAINT FK_61A6902C1823061F FOREIGN KEY (contrat_id) REFERENCES contrat (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contrat_document');
    }
}
