<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205202041 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add author, copyright, owner, keywords, locked, blocked, ttl and frequency to series.';
    }

    public function up(Schema $schema): void
    {
        // The generated migration also rebuilt the episode table, because the SQLite schema comparator
        // reports a foreign key difference that does not exist. That part is left out.
        $this->addSql('ALTER TABLE series ADD COLUMN author VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE series ADD COLUMN copyright VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE series ADD COLUMN owner_name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE series ADD COLUMN owner_email VARCHAR(180) DEFAULT NULL');
        // SQLite cannot add a NOT NULL column without a default value.
        $this->addSql("ALTER TABLE series ADD COLUMN keywords CLOB NOT NULL DEFAULT '[]'");
        $this->addSql('ALTER TABLE series ADD COLUMN locked BOOLEAN NOT NULL DEFAULT 1');
        $this->addSql('ALTER TABLE series ADD COLUMN blocked BOOLEAN NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE series ADD COLUMN ttl INTEGER NOT NULL DEFAULT 60');
        $this->addSql('ALTER TABLE series ADD COLUMN frequency VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE series DROP COLUMN author');
        $this->addSql('ALTER TABLE series DROP COLUMN copyright');
        $this->addSql('ALTER TABLE series DROP COLUMN owner_name');
        $this->addSql('ALTER TABLE series DROP COLUMN owner_email');
        $this->addSql('ALTER TABLE series DROP COLUMN keywords');
        $this->addSql('ALTER TABLE series DROP COLUMN locked');
        $this->addSql('ALTER TABLE series DROP COLUMN blocked');
        $this->addSql('ALTER TABLE series DROP COLUMN ttl');
        $this->addSql('ALTER TABLE series DROP COLUMN frequency');
    }
}
