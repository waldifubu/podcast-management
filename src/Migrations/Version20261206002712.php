<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206002712 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__episode AS SELECT id, guid, title, description, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id, content, author, keywords FROM episode');
        $this->addSql('DROP TABLE episode');
        $this->addSql('CREATE TABLE episode (id BLOB NOT NULL, guid BLOB NOT NULL, title VARCHAR(255) NOT NULL, description CLOB NOT NULL, episode_number INTEGER DEFAULT NULL, episode_type VARCHAR(20) NOT NULL, explicit BOOLEAN NOT NULL, status VARCHAR(20) NOT NULL, published_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, series_id BLOB NOT NULL, radioplay_id BLOB DEFAULT NULL, cover_id BLOB DEFAULT NULL, content CLOB DEFAULT \'\' NOT NULL, author VARCHAR(255) DEFAULT NULL, keywords CLOB DEFAULT \'[]\' NOT NULL, PRIMARY KEY (id), FOREIGN KEY (series_id) REFERENCES series (id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (radioplay_id) REFERENCES radioplay (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (cover_id) REFERENCES cover (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO episode (id, guid, title, description, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id, content, author, keywords) SELECT id, guid, title, description, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id, content, author, keywords FROM __temp__episode');
        $this->addSql('DROP TABLE __temp__episode');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA2B6FCFB2 ON episode (guid)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDABBC203DD ON episode (radioplay_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA922726E9 ON episode (cover_id)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA7B00651CE0D4FDE1 ON episode (status, published_at)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA5278319C ON episode (series_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__episode AS SELECT id, guid, title, description, content, author, keywords, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id FROM episode');
        $this->addSql('DROP TABLE episode');
        $this->addSql('CREATE TABLE episode (id BLOB NOT NULL, guid BLOB NOT NULL, title VARCHAR(255) NOT NULL, description CLOB NOT NULL, content CLOB DEFAULT \'\' NOT NULL, author VARCHAR(255) DEFAULT NULL, keywords CLOB DEFAULT \'[]\' NOT NULL, episode_number INTEGER DEFAULT NULL, episode_type VARCHAR(20) NOT NULL, explicit BOOLEAN NOT NULL, status VARCHAR(20) NOT NULL, published_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, series_id BLOB NOT NULL, radioplay_id BLOB DEFAULT NULL, cover_id BLOB DEFAULT NULL, season_number INTEGER DEFAULT NULL, PRIMARY KEY (id), FOREIGN KEY (series_id) REFERENCES series (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (radioplay_id) REFERENCES radioplay (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (cover_id) REFERENCES cover (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO episode (id, guid, title, description, content, author, keywords, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id) SELECT id, guid, title, description, content, author, keywords, episode_number, episode_type, explicit, status, published_at, created_at, updated_at, series_id, radioplay_id, cover_id FROM __temp__episode');
        $this->addSql('DROP TABLE __temp__episode');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA2B6FCFB2 ON episode (guid)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDABBC203DD ON episode (radioplay_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA922726E9 ON episode (cover_id)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA7B00651CE0D4FDE1 ON episode (status, published_at)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA5278319C ON episode (series_id)');
    }
}
