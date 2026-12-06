<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make series.owner_email required (NOT NULL).';
    }

    public function up(Schema $schema): void
    {
        // SQLite cannot change a column to NOT NULL, so the column is replaced: add a NOT NULL column with a default,
        // copy the old values, drop the old column and rename the new one. Rows without an address get a placeholder
        // that the editor has to replace (Apple Podcasts and Spotify send a verification code to it).
        $this->addSql("ALTER TABLE series ADD COLUMN owner_email_required VARCHAR(180) NOT NULL DEFAULT 'owner@example.com'");
        $this->addSql("UPDATE series SET owner_email_required = COALESCE(NULLIF(TRIM(owner_email), ''), 'owner@example.com')");
        $this->addSql('ALTER TABLE series DROP COLUMN owner_email');
        $this->addSql('ALTER TABLE series RENAME COLUMN owner_email_required TO owner_email');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE series ADD COLUMN owner_email_nullable VARCHAR(180) DEFAULT NULL');
        $this->addSql('UPDATE series SET owner_email_nullable = owner_email');
        $this->addSql('ALTER TABLE series DROP COLUMN owner_email');
        $this->addSql('ALTER TABLE series RENAME COLUMN owner_email_nullable TO owner_email');
    }
}
