<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rôles « Créateur de fiches » (ROLE_MONITEUR) / Administrateur :
 * - connexion par identifiant au lieu de l'email (identifiant = partie avant le @,
 *   suffixée par l'id en cas de doublon) ;
 * - interrupteur « actif » pour couper un accès sans supprimer le compte ;
 * - lien optionnel compte -> rédacteur (initiales qui signent les fiches) ;
 * - les comptes non administrateurs deviennent créateurs de fiches.
 */
final class Version20261214140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes : identifiant, actif, lien rédacteur, ROLE_MONITEUR';
    }

    public function up(Schema $schema): void
    {
        // 1. Nouvelles colonnes
        $this->addSql('ALTER TABLE user ADD identifiant VARCHAR(50) DEFAULT NULL, ADD actif TINYINT DEFAULT 1 NOT NULL, ADD redacteur_id INT DEFAULT NULL');

        // 2. Identifiant déduit de l'email, puis dédoublonné
        $this->addSql("UPDATE user SET identifiant = LOWER(LEFT(SUBSTRING_INDEX(email, '@', 1), 40))");
        $this->addSql('UPDATE user u JOIN (SELECT identifiant FROM user GROUP BY identifiant HAVING COUNT(*) > 1) d ON d.identifiant = u.identifiant SET u.identifiant = CONCAT(u.identifiant, u.id)');

        // 3. Email remplacé par l'identifiant
        $this->addSql('DROP INDEX UNIQ_IDENTIFIER_EMAIL ON user');
        $this->addSql('ALTER TABLE user DROP email, MODIFY identifiant VARCHAR(50) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_IDENTIFIER_IDENTIFIANT ON user (identifiant)');

        // 4. Lien vers le rédacteur
        $this->addSql('ALTER TABLE user ADD CONSTRAINT FK_8D93D649764D0490 FOREIGN KEY (redacteur_id) REFERENCES redacteur (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649764D0490 ON user (redacteur_id)');

        // 5. Rôles : tout compte non administrateur devient créateur de fiches
        $this->addSql("UPDATE user SET roles = '[\"ROLE_ADMIN\"]' WHERE roles LIKE '%ROLE_ADMIN%'");
        $this->addSql("UPDATE user SET roles = '[\"ROLE_MONITEUR\"]' WHERE roles NOT LIKE '%ROLE_ADMIN%'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP FOREIGN KEY FK_8D93D649764D0490');
        $this->addSql('DROP INDEX UNIQ_8D93D649764D0490 ON user');
        $this->addSql('DROP INDEX UNIQ_IDENTIFIER_IDENTIFIANT ON user');
        $this->addSql('ALTER TABLE user ADD email VARCHAR(180) DEFAULT NULL');
        $this->addSql("UPDATE user SET email = CONCAT(identifiant, '@esat.local')");
        $this->addSql('ALTER TABLE user DROP identifiant, DROP actif, DROP redacteur_id, MODIFY email VARCHAR(180) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL ON user (email)');
        $this->addSql("UPDATE user SET roles = '[]' WHERE roles NOT LIKE '%ROLE_ADMIN%'");
    }
}
