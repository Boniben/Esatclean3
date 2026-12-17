<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Produit enrichi : photo (nommée d'après le code), référence client, pH, précisions d'utilisation,
 * + tables action_chimique et temperature (nom + picto) reliées au produit en 0-n,
 * + table fournisseur (0 à 3 par produit) et surface_application (nom + couleur, 0 ou 1 par produit).
 * Toutes désactivables. Aucune donnée créée : tout se saisit dans l'admin.
 */
final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produit : photo, référence client, pH, précisions, actions chimiques, températures, fournisseurs, surface d\'application';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD photo VARCHAR(50) DEFAULT NULL, ADD reference_client VARCHAR(25) DEFAULT NULL, ADD ph NUMERIC(4, 2) DEFAULT NULL');

        $this->addSql('CREATE TABLE action_chimique (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, picto VARCHAR(50) DEFAULT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE temperature (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, picto VARCHAR(50) DEFAULT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');

        $this->addSql('CREATE TABLE produit_action_chimique (produit_id INT NOT NULL, action_chimique_id INT NOT NULL, INDEX IDX_46128523F347EFB (produit_id), INDEX IDX_46128523DAE7ADFE (action_chimique_id), PRIMARY KEY(produit_id, action_chimique_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE produit_temperature (produit_id INT NOT NULL, temperature_id INT NOT NULL, INDEX IDX_C0566EE8F347EFB (produit_id), INDEX IDX_C0566EE8D9835775 (temperature_id), PRIMARY KEY(produit_id, temperature_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_46128523F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_46128523DAE7ADFE FOREIGN KEY (action_chimique_id) REFERENCES action_chimique (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_temperature ADD CONSTRAINT FK_C0566EE8F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_temperature ADD CONSTRAINT FK_C0566EE8D9835775 FOREIGN KEY (temperature_id) REFERENCES temperature (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE fournisseur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE produit_fournisseur (produit_id INT NOT NULL, fournisseur_id INT NOT NULL, INDEX IDX_48868EB6F347EFB (produit_id), INDEX IDX_48868EB6670C757F (fournisseur_id), PRIMARY KEY(produit_id, fournisseur_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit_fournisseur ADD CONSTRAINT FK_48868EB6F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_fournisseur ADD CONSTRAINT FK_48868EB6670C757F FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE surface_application (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, couleur VARCHAR(20) DEFAULT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit ADD precisions_utilisation LONGTEXT DEFAULT NULL, ADD surface_application_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE produit ADD CONSTRAINT FK_29A5EC277292D091 FOREIGN KEY (surface_application_id) REFERENCES surface_application (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_29A5EC277292D091 ON produit (surface_application_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit DROP FOREIGN KEY FK_29A5EC277292D091');
        $this->addSql('DROP INDEX IDX_29A5EC277292D091 ON produit');
        $this->addSql('ALTER TABLE produit DROP precisions_utilisation, DROP surface_application_id');
        $this->addSql('ALTER TABLE produit_fournisseur DROP FOREIGN KEY FK_48868EB6F347EFB');
        $this->addSql('ALTER TABLE produit_fournisseur DROP FOREIGN KEY FK_48868EB6670C757F');
        $this->addSql('DROP TABLE produit_fournisseur');
        $this->addSql('DROP TABLE fournisseur');
        $this->addSql('DROP TABLE surface_application');
        $this->addSql('ALTER TABLE produit_action_chimique DROP FOREIGN KEY FK_46128523F347EFB');
        $this->addSql('ALTER TABLE produit_action_chimique DROP FOREIGN KEY FK_46128523DAE7ADFE');
        $this->addSql('ALTER TABLE produit_temperature DROP FOREIGN KEY FK_C0566EE8F347EFB');
        $this->addSql('ALTER TABLE produit_temperature DROP FOREIGN KEY FK_C0566EE8D9835775');
        $this->addSql('DROP TABLE produit_action_chimique');
        $this->addSql('DROP TABLE produit_temperature');
        $this->addSql('DROP TABLE action_chimique');
        $this->addSql('DROP TABLE temperature');
        $this->addSql('ALTER TABLE produit DROP photo, DROP reference_client, DROP ph');
    }
}
