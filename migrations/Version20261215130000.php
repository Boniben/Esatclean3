<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Date de désactivation des vigilances. Les vigilances déjà désactivées
 * reçoivent la date du jour de la migration.
 */
final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vigilance : colonne date_desactivation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vigilance ADD date_desactivation DATETIME DEFAULT NULL');
        $this->addSql('UPDATE vigilance SET date_desactivation = NOW() WHERE actif = 0 AND date_desactivation IS NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vigilance DROP date_desactivation');
    }
}
