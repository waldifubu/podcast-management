<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206171000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add series.website_url, the link of the feed channel.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE series ADD COLUMN website_url VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE series DROP COLUMN website_url');
    }
}
