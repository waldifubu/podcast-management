<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Assign people to series and episodes, each with its own group and role.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE series_person (id BLOB NOT NULL, person_group VARCHAR(50) NOT NULL, role VARCHAR(50) NOT NULL, position INTEGER NOT NULL, series_id BLOB NOT NULL, person_id BLOB NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_SERIES_PERSON_SERIES FOREIGN KEY (series_id) REFERENCES series (id) ON DELETE CASCADE, CONSTRAINT FK_SERIES_PERSON_PERSON FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE)');
        $this->addSql('CREATE INDEX IDX_SERIES_PERSON_SERIES ON series_person (series_id)');
        $this->addSql('CREATE INDEX IDX_SERIES_PERSON_PERSON ON series_person (person_id)');
        $this->addSql('CREATE TABLE episode_person (id BLOB NOT NULL, person_group VARCHAR(50) NOT NULL, role VARCHAR(50) NOT NULL, position INTEGER NOT NULL, episode_id BLOB NOT NULL, person_id BLOB NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_EPISODE_PERSON_EPISODE FOREIGN KEY (episode_id) REFERENCES episode (id) ON DELETE CASCADE, CONSTRAINT FK_EPISODE_PERSON_PERSON FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE)');
        $this->addSql('CREATE INDEX IDX_EPISODE_PERSON_EPISODE ON episode_person (episode_id)');
        $this->addSql('CREATE INDEX IDX_EPISODE_PERSON_PERSON ON episode_person (person_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE episode_person');
        $this->addSql('DROP TABLE series_person');
    }
}
