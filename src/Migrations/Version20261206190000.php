<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the person table (podcast:person).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE person (id BLOB NOT NULL, name VARCHAR(128) NOT NULL, person_group VARCHAR(50) NOT NULL, role VARCHAR(50) NOT NULL, href VARCHAR(255) DEFAULT NULL, img VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE person');
    }
}
