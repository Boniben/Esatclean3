<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fiches des besoins au chargement : quantités enregistrées par prestation, fiches
 * d'intervention retenues et signal « Quantité à revoir ».
 */
final class Version20261223170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fiches des besoins au chargement : prestation, fiches retenues et quantités';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fiche_chargement (id INT AUTO_INCREMENT NOT NULL, periode VARCHAR(10) NOT NULL, heure_debut TIME NOT NULL, heure_fin TIME NOT NULL, a_revoir TINYINT DEFAULT 0 NOT NULL, raisons LONGTEXT DEFAULT NULL, modifiee_le DATETIME DEFAULT NULL, validee_le DATETIME NOT NULL, validee_par_id INT DEFAULT NULL, contrat_id INT NOT NULL, jour_de_la_semaine_id INT NOT NULL, INDEX IDX_986483AF629A7BB2 (validee_par_id), INDEX IDX_986483AF1823061F (contrat_id), INDEX IDX_986483AF66E7924B (jour_de_la_semaine_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE fiche_chargement_intervention (id INT AUTO_INCREMENT NOT NULL, zone VARCHAR(255) NOT NULL, retenue TINYINT NOT NULL, empreinte VARCHAR(40) NOT NULL, fiche_chargement_id INT NOT NULL, intervention_id INT DEFAULT NULL, INDEX IDX_9A0F5D62EE14B13C (fiche_chargement_id), INDEX IDX_9A0F5D628EAE3863 (intervention_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE fiche_chargement_ligne (id INT AUTO_INCREMENT NOT NULL, quantite INT DEFAULT NULL, fiche_chargement_id INT NOT NULL, necessaire_id INT DEFAULT NULL, meo_produit_id INT DEFAULT NULL, INDEX IDX_8480D77AEE14B13C (fiche_chargement_id), INDEX IDX_8480D77A4A496C65 (necessaire_id), INDEX IDX_8480D77AA47E23EE (meo_produit_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE fiche_chargement ADD CONSTRAINT FK_986483AF629A7BB2 FOREIGN KEY (validee_par_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE fiche_chargement ADD CONSTRAINT FK_986483AF1823061F FOREIGN KEY (contrat_id) REFERENCES contrat (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE fiche_chargement ADD CONSTRAINT FK_986483AF66E7924B FOREIGN KEY (jour_de_la_semaine_id) REFERENCES jour_de_la_semaine (id)');
        $this->addSql('ALTER TABLE fiche_chargement_intervention ADD CONSTRAINT FK_9A0F5D62EE14B13C FOREIGN KEY (fiche_chargement_id) REFERENCES fiche_chargement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE fiche_chargement_intervention ADD CONSTRAINT FK_9A0F5D628EAE3863 FOREIGN KEY (intervention_id) REFERENCES intervention (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD CONSTRAINT FK_8480D77AEE14B13C FOREIGN KEY (fiche_chargement_id) REFERENCES fiche_chargement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD CONSTRAINT FK_8480D77A4A496C65 FOREIGN KEY (necessaire_id) REFERENCES necessaire (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE fiche_chargement_ligne ADD CONSTRAINT FK_8480D77AA47E23EE FOREIGN KEY (meo_produit_id) REFERENCES meo_produit (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE fiche_chargement_ligne');
        $this->addSql('DROP TABLE fiche_chargement_intervention');
        $this->addSql('DROP TABLE fiche_chargement');
    }
}
