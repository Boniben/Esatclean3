<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Procédures d'utilisation : une ligne par fichier PDF ou Word déposé (version en cours et historique).
 */
final class Version20261223090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table procedure_document (procédures utilisateur, moniteur, administrateur)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE procedure_document (id INT AUTO_INCREMENT NOT NULL, niveau VARCHAR(20) NOT NULL, format VARCHAR(5) NOT NULL, fichier VARCHAR(120) NOT NULL, nom_origine VARCHAR(255) NOT NULL, depose_par VARCHAR(50) DEFAULT NULL, date_depot DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE procedure_document');
    }
}
