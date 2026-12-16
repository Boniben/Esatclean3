<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Remplacement d'un produit (changement de fournisseur) :
 *  - produit.remplace_par_id : l'ancien produit pointe vers celui qui le remplace ;
 *  - table remplacement_produit : journal des remplacements (brouillon de l'assistant,
 *    choix faits, correspondances ancien → nouveau, utilisées par l'annulation) ;
 *  - intervention.alertes_remplacement : messages orange (« à vérifier ») et rouges laissés
 *    sur les fiches par un remplacement, effacés à la mise à jour de la fiche.
 */
final class Version20261216150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remplacement de produit : lien remplacé par, journal des remplacements, alertes sur les fiches';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD remplace_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE produit ADD CONSTRAINT FK_29A5EC27A7377412 FOREIGN KEY (remplace_par_id) REFERENCES produit (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_29A5EC27A7377412 ON produit (remplace_par_id)');

        $this->addSql('CREATE TABLE remplacement_produit (
            id INT AUTO_INCREMENT NOT NULL,
            ancien_produit_id INT DEFAULT NULL,
            nouveau_produit_id INT DEFAULT NULL,
            ancien_libelle VARCHAR(255) NOT NULL,
            nouveau_libelle VARCHAR(255) DEFAULT NULL,
            statut VARCHAR(20) NOT NULL,
            auteur VARCHAR(180) DEFAULT NULL,
            date_creation DATETIME NOT NULL,
            date_validation DATETIME DEFAULT NULL,
            choix JSON DEFAULT NULL,
            correspondances JSON DEFAULT NULL,
            INDEX IDX_REMPL_ANCIEN (ancien_produit_id),
            INDEX IDX_REMPL_NOUVEAU (nouveau_produit_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE remplacement_produit ADD CONSTRAINT FK_REMPL_ANCIEN FOREIGN KEY (ancien_produit_id) REFERENCES produit (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE remplacement_produit ADD CONSTRAINT FK_REMPL_NOUVEAU FOREIGN KEY (nouveau_produit_id) REFERENCES produit (id) ON DELETE SET NULL');

        $this->addSql('ALTER TABLE intervention ADD alertes_remplacement JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE intervention DROP alertes_remplacement');
        $this->addSql('DROP TABLE remplacement_produit');
        $this->addSql('ALTER TABLE produit DROP FOREIGN KEY FK_29A5EC27A7377412');
        $this->addSql('DROP INDEX IDX_29A5EC27A7377412 ON produit');
        $this->addSql('ALTER TABLE produit DROP remplace_par_id');
    }
}
