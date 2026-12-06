<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the season (number and title) to episodes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE episode ADD COLUMN season_number INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE episode ADD COLUMN season_name VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE episode DROP COLUMN season_number');
        $this->addSql('ALTER TABLE episode DROP COLUMN season_name');
    }
}
