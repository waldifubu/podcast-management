<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205211445 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add content, author and keywords to episode.';
    }

    public function up(Schema $schema): void
    {
        // The generated migration rebuilt the episode table, because the SQLite schema comparator reports
        // a foreign key difference that does not exist. Adding the columns is enough.
        $this->addSql("ALTER TABLE episode ADD COLUMN content CLOB NOT NULL DEFAULT ''");
        $this->addSql('ALTER TABLE episode ADD COLUMN author VARCHAR(255) DEFAULT NULL');
        $this->addSql("ALTER TABLE episode ADD COLUMN keywords CLOB NOT NULL DEFAULT '[]'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE episode DROP COLUMN content');
        $this->addSql('ALTER TABLE episode DROP COLUMN author');
        $this->addSql('ALTER TABLE episode DROP COLUMN keywords');
    }
}
