<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Documents des contrats : date à laquelle une version a été remplacée (bouton Supprimer rouge après un an).
 */
final class Version20261223180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date de remplacement des documents de contrat';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contrat_document ADD date_remplacement DATETIME DEFAULT NULL');
        // Versions déjà remplacées : la date du dépôt suivant du même document.
        $this->addSql('UPDATE contrat_document d JOIN (SELECT a.id, MIN(b.date_depot) AS suivant FROM contrat_document a JOIN contrat_document b ON b.contrat_id = a.contrat_id AND b.type = a.type AND (b.date_depot > a.date_depot OR (b.date_depot = a.date_depot AND b.id > a.id)) GROUP BY a.id) s ON s.id = d.id SET d.date_remplacement = s.suivant');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contrat_document DROP date_remplacement');
    }
}
