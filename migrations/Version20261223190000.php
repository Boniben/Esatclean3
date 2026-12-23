<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sous-consommables : déclinaisons d'un consommable (tailles…) avec référence, fournisseur et picto.
 */
final class Version20261223190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table sous_consommable';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE sous_consommable (id INT AUTO_INCREMENT NOT NULL, necessaire_id INT NOT NULL, fournisseur_id INT DEFAULT NULL, numero INT NOT NULL, nom VARCHAR(100) NOT NULL, reference_client VARCHAR(25) DEFAULT NULL, picto VARCHAR(100) DEFAULT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, INDEX IDX_E0750C7E4A496C65 (necessaire_id), INDEX IDX_E0750C7E670C757F (fournisseur_id), UNIQUE INDEX uniq_sous_consommable_numero (necessaire_id, numero), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE sous_consommable ADD CONSTRAINT FK_E0750C7E4A496C65 FOREIGN KEY (necessaire_id) REFERENCES necessaire (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sous_consommable ADD CONSTRAINT FK_E0750C7E670C757F FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sous_consommable');
    }
}
