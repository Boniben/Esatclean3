<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Magnets : modèles (magnet) et leurs cases (magnet_case). */
final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Magnets : tables magnet et magnet_case';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE magnet (id INT AUTO_INCREMENT NOT NULL, type_necessaire_id INT DEFAULT NULL, nom VARCHAR(100) NOT NULL, hauteur NUMERIC(5, 2) NOT NULL, cible VARCHAR(20) NOT NULL, INDEX IDX_AA0E08D3AA4DB50 (type_necessaire_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE magnet_case (id INT AUTO_INCREMENT NOT NULL, magnet_id INT NOT NULL, position INT DEFAULT 0 NOT NULL, largeur NUMERIC(5, 2) NOT NULL, fond VARCHAR(30) DEFAULT NULL, texte_haut VARCHAR(30) DEFAULT NULL, texte_milieu VARCHAR(30) DEFAULT NULL, texte_bas VARCHAR(30) DEFAULT NULL, taille_haut SMALLINT DEFAULT NULL, taille_milieu SMALLINT DEFAULT NULL, taille_bas SMALLINT DEFAULT NULL, INDEX IDX_99B369EE7041DED (magnet_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE magnet ADD CONSTRAINT FK_MAGNET_TYPE_NECESSAIRE FOREIGN KEY (type_necessaire_id) REFERENCES type_necessaire (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE magnet_case ADD CONSTRAINT FK_MAGNET_CASE_MAGNET FOREIGN KEY (magnet_id) REFERENCES magnet (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE magnet_case DROP FOREIGN KEY FK_MAGNET_CASE_MAGNET');
        $this->addSql('ALTER TABLE magnet DROP FOREIGN KEY FK_MAGNET_TYPE_NECESSAIRE');
        $this->addSql('DROP TABLE magnet_case');
        $this->addSql('DROP TABLE magnet');
    }
}
