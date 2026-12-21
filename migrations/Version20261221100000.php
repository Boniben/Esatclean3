<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Matériel mécanisé ou non : booléen sur necessaire (ne concerne que le type Matériel).
 * Tous les matériels existants partent à « non mécanisé ».
 */
final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'necessaire.mecanise (matériel mécanisé ou non)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE necessaire ADD mecanise TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE necessaire DROP mecanise');
    }
}
