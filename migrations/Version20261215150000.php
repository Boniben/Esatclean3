<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Données déjà désactivées sans date de désactivation : on met la date du jour,
 * pour afficher la colonne « Désactivé le » et lancer le délai d'un an avant suppression.
 */
final class Version20261215150000 extends AbstractMigration
{
    private const TABLES = ['actions', 'contenant', 'meo_produit', 'moyen_dosage', 'necessaire', 'produit', 'type_support', 'type_zone'];

    public function getDescription(): string
    {
        return 'Dates de désactivation manquantes remplies avec la date du jour';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('UPDATE %s SET date_desactivation = NOW() WHERE actif = 0 AND date_desactivation IS NULL', $table));
        }
    }

    public function down(Schema $schema): void
    {
        // Rien à défaire : on ne sait plus quelles dates étaient vides.
    }
}
