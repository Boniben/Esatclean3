<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptage des supports d'une zone : chaque type de support se compte en nombre ou en m²,
 * chaque support d'une zone porte une valeur (1 tant qu'il n'a pas été compté).
 */
final class Version20261223150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supports : unité (nombre ou m²) par type, valeur comptée par support de zone';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE type_support ADD unite VARCHAR(10) DEFAULT 'nombre' NOT NULL");
        $this->addSql("ALTER TABLE support_client ADD valeur NUMERIC(8, 2) DEFAULT '1.00' NOT NULL, ADD unite_comptee VARCHAR(10) DEFAULT NULL");
        $this->addSql("UPDATE type_support SET unite = 'surface' WHERE nom = 'sol' OR nom LIKE 'sol %' OR nom IN ('mur', 'plafond', 'faïence', 'vitrine')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE support_client DROP valeur, DROP unite_comptee');
        $this->addSql('ALTER TABLE type_support DROP unite');
    }
}
