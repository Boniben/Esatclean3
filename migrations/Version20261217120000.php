<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sommaire des contrats : rubriques fixes (A à G) modifiables depuis l'admin.
 * + contrat.sommaire_a_reimprimer / sommaire_modifications / sommaire_modifie_le (voyant rouge).
 * Reprend les titres du modèle actuel ; E est la rubrique sous laquelle s'affichent les fiches.
 */
final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sommaire : rubriques A à G modifiables, voyant « à réimprimer » sur le contrat';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contrat ADD sommaire_a_reimprimer TINYINT(1) DEFAULT 0 NOT NULL, ADD sommaire_modifications LONGTEXT DEFAULT NULL, ADD sommaire_modifie_le DATETIME DEFAULT NULL');
        $this->addSql('CREATE TABLE sommaire_rubrique (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(150) NOT NULL, position INT NOT NULL, liste_zones TINYINT(1) NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
        $titres = [
            'SUIVI DES PRESTATIONS',
            'PLAN DU SITE',
            'FICHE DES BONNES PRATIQUES',
            'ORGANISATION DE LA PRESTATION',
            'LISTE DES INTERVENTIONS PAR ZONE',
            'VALIDATION CLIENT DE RÉALISATION DE PRESTATION',
            'ARCHIVES DES DOCUMENTS DE SUIVI DES PRESTATIONS',
        ];
        foreach ($titres as $i => $titre) {
            $this->addSql('INSERT INTO sommaire_rubrique (titre, position, liste_zones) VALUES (?, ?, ?)', [$titre, $i + 1, $i === 4 ? 1 : 0]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sommaire_rubrique');
        $this->addSql('ALTER TABLE contrat DROP sommaire_a_reimprimer, DROP sommaire_modifications, DROP sommaire_modifie_le');
    }
}
