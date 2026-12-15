<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fiche d'intervention : mémorise les éléments supprimés par l'admin
 * alors qu'ils figuraient sur la fiche (affichés derrière le voyant rouge).
 */
final class Version20261215140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Intervention : colonne elements_supprimes (JSON)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention ADD elements_supprimes JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention DROP elements_supprimes');
    }
}
