<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Date de désactivation des vigilances + date remplie pour les données
 * déjà désactivées qui n'en avaient pas (on met la date du jour de la migration).
 */
final class Version20261215130000 extends AbstractMigration
{
    private const TABLES = ['actions', 'contenant', 'meo_produit', 'moyen_dosage', 'necessaire', 'produit', 'type_support', 'type_zone', 'vigilance'];

    public function getDescription(): string
    {
        return 'Vigilance : colonne date_desactivation ; dates de désactivation manquantes remplies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vigilance ADD date_desactivation DATETIME DEFAULT NULL');
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('UPDATE %s SET date_desactivation = NOW() WHERE actif = 0 AND date_desactivation IS NULL', $table));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vigilance DROP date_desactivation');
    }
}
