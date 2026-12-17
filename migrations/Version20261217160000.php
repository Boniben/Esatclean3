<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les actions chimiques ne sont plus une table à part : ce sont les nécessaires de type Tâche
 * cochés « action chimique ». Supprime la table action_chimique (vide chez Benjamin) et
 * rebranche produit_action_chimique sur necessaire.
 */
final class Version20261217160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Actions chimiques = tâches cochées : necessaire.action_chimique, produit_action_chimique → necessaire';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE necessaire ADD action_chimique TINYINT(1) DEFAULT 0 NOT NULL');

        // Les anciens liens visaient la table supprimée : on repart d'une table vide.
        $this->addSql('DROP TABLE produit_action_chimique');
        $this->addSql('DROP TABLE action_chimique');
        $this->addSql('CREATE TABLE produit_action_chimique (produit_id INT NOT NULL, necessaire_id INT NOT NULL, INDEX IDX_46128523F347EFB (produit_id), INDEX IDX_461285234A496C65 (necessaire_id), PRIMARY KEY(produit_id, necessaire_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_46128523F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_461285234A496C65 FOREIGN KEY (necessaire_id) REFERENCES necessaire (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE produit_action_chimique');
        $this->addSql('CREATE TABLE action_chimique (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, picto VARCHAR(50) DEFAULT NULL, actif TINYINT(1) DEFAULT 1 NOT NULL, date_desactivation DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE produit_action_chimique (produit_id INT NOT NULL, action_chimique_id INT NOT NULL, INDEX IDX_46128523F347EFB (produit_id), INDEX IDX_46128523DAE7ADFE (action_chimique_id), PRIMARY KEY(produit_id, action_chimique_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_46128523F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE produit_action_chimique ADD CONSTRAINT FK_46128523DAE7ADFE FOREIGN KEY (action_chimique_id) REFERENCES action_chimique (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE necessaire DROP action_chimique');
    }
}
