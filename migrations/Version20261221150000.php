<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lexique : documents (sommaire, historique des codes, fiches) à (ré)imprimer.
 * Au départ, tout le lexique est à imprimer : sommaire + historique de chaque famille
 * (produits et chaque type de nécessaire) et fiche de chaque élément actif.
 */
final class Version20261221150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table lexique_a_imprimer (voyants du lexique)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE lexique_a_imprimer (id INT AUTO_INCREMENT NOT NULL, famille VARCHAR(20) NOT NULL, document VARCHAR(12) NOT NULL, element_id INT NOT NULL, motif VARCHAR(20) NOT NULL, date_signalement DATETIME NOT NULL, UNIQUE INDEX uniq_lexique_a_imprimer (famille, document, element_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');

        foreach (['sommaire', 'historique'] as $doc) {
            $this->addSql("INSERT INTO lexique_a_imprimer (famille, document, element_id, motif, date_signalement) VALUES ('produit', '$doc', 0, 'ajout', NOW())");
            $this->addSql("INSERT INTO lexique_a_imprimer (famille, document, element_id, motif, date_signalement) SELECT CAST(id AS CHAR), '$doc', 0, 'ajout', NOW() FROM type_necessaire");
        }
        $this->addSql("INSERT INTO lexique_a_imprimer (famille, document, element_id, motif, date_signalement) SELECT 'produit', 'fiche', id, 'ajout', NOW() FROM produit WHERE actif = 1");
        $this->addSql("INSERT INTO lexique_a_imprimer (famille, document, element_id, motif, date_signalement) SELECT CAST(type_necessaire_id AS CHAR), 'fiche', id, 'ajout', NOW() FROM necessaire WHERE actif = 1");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE lexique_a_imprimer');
    }
}
