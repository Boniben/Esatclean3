<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Magnets : texte libre saisi pour chaque emplacement (haut, milieu, bas) d'une case. */
final class Version20261221110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Magnets : texte libre par emplacement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE magnet_case ADD libre_haut VARCHAR(100) DEFAULT NULL, ADD libre_milieu VARCHAR(100) DEFAULT NULL, ADD libre_bas VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE magnet_case DROP libre_haut, DROP libre_milieu, DROP libre_bas');
    }
}
