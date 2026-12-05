<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205200233 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the series, episode, radioplay and cover tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cover (id BLOB NOT NULL, width INTEGER DEFAULT NULL, height INTEGER DEFAULT NULL, created_at DATETIME NOT NULL, file_storage_key VARCHAR(1024) NOT NULL, file_original_filename VARCHAR(255) NOT NULL, file_mime_type VARCHAR(127) NOT NULL, file_size_in_bytes BIGINT NOT NULL, file_checksum CHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE episode (id BLOB NOT NULL, guid BLOB NOT NULL, title VARCHAR(255) NOT NULL, description CLOB NOT NULL, season_number INTEGER DEFAULT NULL, episode_number INTEGER DEFAULT NULL, episode_type VARCHAR(20) NOT NULL, explicit BOOLEAN NOT NULL, status VARCHAR(20) NOT NULL, published_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, series_id BLOB NOT NULL, radioplay_id BLOB DEFAULT NULL, cover_id BLOB DEFAULT NULL, PRIMARY KEY (id), FOREIGN KEY (series_id) REFERENCES series (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (radioplay_id) REFERENCES radioplay (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, FOREIGN KEY (cover_id) REFERENCES cover (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA2B6FCFB2 ON episode (guid)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDABBC203DD ON episode (radioplay_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_DDAA1CDA922726E9 ON episode (cover_id)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA7B00651CE0D4FDE1 ON episode (status, published_at)');
        $this->addSql('CREATE INDEX IDX_DDAA1CDA5278319C ON episode (series_id)');
        $this->addSql('CREATE TABLE radioplay (id BLOB NOT NULL, duration_in_seconds INTEGER DEFAULT NULL, created_at DATETIME NOT NULL, file_storage_key VARCHAR(1024) NOT NULL, file_original_filename VARCHAR(255) NOT NULL, file_mime_type VARCHAR(127) NOT NULL, file_size_in_bytes BIGINT NOT NULL, file_checksum CHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE series (id BLOB NOT NULL, slug VARCHAR(190) NOT NULL, title VARCHAR(255) NOT NULL, description CLOB NOT NULL, language VARCHAR(35) NOT NULL, status VARCHAR(20) NOT NULL, published_at DATETIME DEFAULT NULL, explicit BOOLEAN NOT NULL, complete BOOLEAN NOT NULL, type VARCHAR(20) NOT NULL, category VARCHAR(50) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, cover_id BLOB DEFAULT NULL, PRIMARY KEY (id), FOREIGN KEY (cover_id) REFERENCES cover (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3A10012D989D9B62 ON series (slug)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3A10012D922726E9 ON series (cover_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE episode');
        $this->addSql('DROP TABLE series');
        $this->addSql('DROP TABLE radioplay');
        $this->addSql('DROP TABLE cover');
    }
}
