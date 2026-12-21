<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Magnets : le texte libre se saisit sur la page d'impression, plus dans le modèle.
 * Retire les colonnes libre_* si une version de test les avait créées.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Magnets : retrait des colonnes libre_* (texte libre saisi à l\'impression)';
    }

    public function up(Schema $schema): void
    {
        $colonnes = array_map(fn ($c) => $c->getName(), $this->connection->createSchemaManager()->listTableColumns('magnet_case'));
        foreach (['libre_haut', 'libre_milieu', 'libre_bas'] as $colonne) {
            if (in_array($colonne, $colonnes, true)) {
                $this->addSql('ALTER TABLE magnet_case DROP '.$colonne);
            }
        }
    }

    public function down(Schema $schema): void
    {
    }
}
