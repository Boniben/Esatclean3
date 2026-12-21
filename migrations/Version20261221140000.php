<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Liste « Nouveaux magnets à imprimer » : une ligne par donnée ajoutée, modifiée,
 * réactivée ou remplacée dont le magnet n'a pas encore été réimprimé.
 */
final class Version20261221140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table magnet_a_imprimer (nouveaux magnets à imprimer)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE magnet_a_imprimer (id INT AUTO_INCREMENT NOT NULL, cible VARCHAR(20) NOT NULL, element_id INT NOT NULL, motif VARCHAR(20) NOT NULL, date_signalement DATETIME NOT NULL, UNIQUE INDEX uniq_magnet_a_imprimer (cible, element_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE magnet_a_imprimer');
    }
}
