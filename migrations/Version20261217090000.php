<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sommaire imprimable d'un contrat : complément de titre et détail (ligne par ligne)
 * affichés sous chaque fiche d'intervention dans la partie « E) Liste des interventions par zone ».
 */
final class Version20261217090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sommaire du contrat : complément et détail par fiche d\'intervention';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention ADD sommaire_complement VARCHAR(120) DEFAULT NULL, ADD sommaire_detail LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention DROP sommaire_complement, DROP sommaire_detail');
    }
}
