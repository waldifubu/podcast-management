<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206013500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the storage provider (h3, google, terabox) to the media files of cover and radioplay.';
    }

    public function up(Schema $schema): void
    {
        // All files uploaded so far are in the h3 storage (LocalfileProvider), the only implemented one.
        // SQLite cannot add a NOT NULL column without a default value.
        $this->addSql("ALTER TABLE cover ADD COLUMN file_storage VARCHAR(20) NOT NULL DEFAULT 'h3'");
        $this->addSql("ALTER TABLE radioplay ADD COLUMN file_storage VARCHAR(20) NOT NULL DEFAULT 'h3'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cover DROP COLUMN file_storage');
        $this->addSql('ALTER TABLE radioplay DROP COLUMN file_storage');
    }
}
