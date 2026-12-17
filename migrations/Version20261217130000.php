<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Supprime l'élément de sécurité parasite « 0 » (reliquat de l'ancienne base,
 * sans picto ni libellé). Ne pas choisir d'élément de sécurité = zone vide.
 * Ses éventuels liens vers des fiches sont retirés d'abord.
 */
final class Version20261217130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime l\'élément de sécurité parasite « 0 »';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE esi FROM element_securite_intervention esi INNER JOIN element_securite e ON e.id = esi.element_securite_id WHERE TRIM(e.nom) = '0'");
        $this->addSql("DELETE FROM element_securite WHERE TRIM(nom) = '0'");
    }

    public function down(Schema $schema): void
    {
        // Rien à restaurer : la ligne « 0 » n'avait pas de sens.
    }
}
