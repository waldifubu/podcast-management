<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206172000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow decimals in episode.episode_number (30.1, 30.2).';
    }

    public function up(Schema $schema): void
    {
        // SQLite cannot change the type of a column, so the column is replaced.
        $this->addSql('ALTER TABLE episode ADD COLUMN episode_number_decimal DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('UPDATE episode SET episode_number_decimal = episode_number');
        $this->addSql('ALTER TABLE episode DROP COLUMN episode_number');
        $this->addSql('ALTER TABLE episode RENAME COLUMN episode_number_decimal TO episode_number');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE episode ADD COLUMN episode_number_whole INTEGER DEFAULT NULL');
        $this->addSql('UPDATE episode SET episode_number_whole = CAST(episode_number AS INTEGER)');
        $this->addSql('ALTER TABLE episode DROP COLUMN episode_number');
        $this->addSql('ALTER TABLE episode RENAME COLUMN episode_number_whole TO episode_number');
    }
}
