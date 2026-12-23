<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Prompts pour les images : textes modifiés par l'administrateur. */
final class Version20261223220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Prompts pour les images : table prompt_image';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE prompt_image (cle VARCHAR(30) NOT NULL, texte LONGTEXT NOT NULL, PRIMARY KEY (cle)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE prompt_image');
    }
}
