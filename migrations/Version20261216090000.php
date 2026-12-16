<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Temps de contact, éléments de sécurité et rédacteurs désactivables : colonnes actif et date_desactivation.
 * Les lignes existantes restent actives.
 */
final class Version20261216090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Temps de contact / éléments de sécurité / rédacteurs : colonnes actif et date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE temps_contact ADD actif TINYINT(1) DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE element_securite ADD actif TINYINT(1) DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE redacteur ADD actif TINYINT(1) DEFAULT 1 NOT NULL, ADD date_desactivation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE temps_contact DROP actif, DROP date_desactivation');
        $this->addSql('ALTER TABLE element_securite DROP actif, DROP date_desactivation');
        $this->addSql('ALTER TABLE redacteur DROP actif, DROP date_desactivation');
    }
}
