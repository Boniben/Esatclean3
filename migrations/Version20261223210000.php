<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demandes de devis : coordonnées des fournisseurs, sous-produits, conditionnement
 * (contenance, emballage, quantité par colis) et modèle du document.
 * Fiche des besoins au chargement : quantités par sous-produit et sous-consommable.
 */
final class Version20261223210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Demandes de devis : fournisseurs, sous_produit, conditionnement, modele_devis';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE modele_devis (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) DEFAULT NULL, service VARCHAR(100) DEFAULT NULL, adresse LONGTEXT DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, objet VARCHAR(80) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE sous_produit (id INT AUTO_INCREMENT NOT NULL, numero INT NOT NULL, nom VARCHAR(100) NOT NULL, reference_client VARCHAR(25) DEFAULT NULL, picto VARCHAR(100) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, contenance NUMERIC(8, 2) DEFAULT NULL, contenance_unite VARCHAR(10) DEFAULT NULL, emballage VARCHAR(30) DEFAULT NULL, quantite_colis INT DEFAULT NULL, produit_id INT NOT NULL, fournisseur_id INT DEFAULT NULL, INDEX IDX_AAC946AF347EFB (produit_id), INDEX IDX_AAC946A670C757F (fournisseur_id), UNIQUE INDEX uniq_sous_produit_numero (produit_id, numero), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE sous_produit ADD CONSTRAINT FK_AAC946AF347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sous_produit ADD CONSTRAINT FK_AAC946A670C757F FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE fournisseur ADD contact_nom VARCHAR(100) DEFAULT NULL, ADD contact_fonction VARCHAR(100) DEFAULT NULL, ADD contact_telephone VARCHAR(30) DEFAULT NULL, ADD telephone VARCHAR(30) DEFAULT NULL, ADD email1 VARCHAR(180) DEFAULT NULL, ADD email2 VARCHAR(180) DEFAULT NULL, ADD email3 VARCHAR(180) DEFAULT NULL, ADD adresse LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE necessaire ADD contenance NUMERIC(8, 2) DEFAULT NULL, ADD contenance_unite VARCHAR(10) DEFAULT NULL, ADD emballage VARCHAR(30) DEFAULT NULL, ADD quantite_colis INT DEFAULT NULL');
        $this->addSql('ALTER TABLE produit ADD contenance NUMERIC(8, 2) DEFAULT NULL, ADD contenance_unite VARCHAR(10) DEFAULT NULL, ADD emballage VARCHAR(30) DEFAULT NULL, ADD quantite_colis INT DEFAULT NULL');
        $this->addSql('ALTER TABLE sous_consommable ADD contenance NUMERIC(8, 2) DEFAULT NULL, ADD contenance_unite VARCHAR(10) DEFAULT NULL, ADD emballage VARCHAR(30) DEFAULT NULL, ADD quantite_colis INT DEFAULT NULL');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD sous_consommable_id INT DEFAULT NULL, ADD sous_produit_id INT DEFAULT NULL, ADD INDEX IDX_8480D77AB4F44A35 (sous_consommable_id), ADD INDEX IDX_8480D77AE94C2B11 (sous_produit_id)');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD CONSTRAINT FK_8480D77AB4F44A35 FOREIGN KEY (sous_consommable_id) REFERENCES sous_consommable (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD CONSTRAINT FK_8480D77AE94C2B11 FOREIGN KEY (sous_produit_id) REFERENCES sous_produit (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE fiche_chargement_ligne DROP FOREIGN KEY FK_8480D77AB4F44A35, DROP FOREIGN KEY FK_8480D77AE94C2B11');
        $this->addSql('ALTER TABLE fiche_chargement_ligne DROP INDEX IDX_8480D77AB4F44A35, DROP INDEX IDX_8480D77AE94C2B11, DROP sous_consommable_id, DROP sous_produit_id');
        $this->addSql('ALTER TABLE sous_produit DROP FOREIGN KEY FK_AAC946AF347EFB');
        $this->addSql('ALTER TABLE sous_produit DROP FOREIGN KEY FK_AAC946A670C757F');
        $this->addSql('DROP TABLE modele_devis');
        $this->addSql('DROP TABLE sous_produit');
        $this->addSql('ALTER TABLE fournisseur DROP contact_nom, DROP contact_fonction, DROP contact_telephone, DROP telephone, DROP email1, DROP email2, DROP email3, DROP adresse');
        $this->addSql('ALTER TABLE necessaire DROP contenance, DROP contenance_unite, DROP emballage, DROP quantite_colis');
        $this->addSql('ALTER TABLE produit DROP contenance, DROP contenance_unite, DROP emballage, DROP quantite_colis');
        $this->addSql('ALTER TABLE sous_consommable DROP contenance, DROP contenance_unite, DROP emballage, DROP quantite_colis');
    }
}
