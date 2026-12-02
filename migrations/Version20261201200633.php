<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201200633 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE goal (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, target_value NUMERIC(15, 4) NOT NULL, target_date DATE DEFAULT NULL, direction VARCHAR(10) NOT NULL, created_at DATETIME NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_FCDCEB2E12469DE2 FOREIGN KEY (category_id) REFERENCES measurement_category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FCDCEB2E12469DE2 ON goal (category_id)');
        $this->addSql('CREATE TABLE measurement (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, measured_at DATETIME NOT NULL, value NUMERIC(15, 4) NOT NULL, created_at DATETIME NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_2CE0D81112469DE2 FOREIGN KEY (category_id) REFERENCES measurement_category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_measurement_category_date ON measurement (category_id, measured_at)');
        $this->addSql('CREATE INDEX IDX_2CE0D81112469DE2 ON measurement (category_id)');
        $this->addSql('CREATE TABLE measurement_category (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(100) NOT NULL, unit VARCHAR(30) DEFAULT NULL, description CLOB DEFAULT NULL, created_at DATETIME NOT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_35010460A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_35010460A76ED395 ON measurement_category (user_id)');
        $this->addSql('CREATE TABLE milestone (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, target_value NUMERIC(15, 4) NOT NULL, target_date DATE DEFAULT NULL, created_at DATETIME NOT NULL, goal_id INTEGER NOT NULL, CONSTRAINT FK_4FAC8382667D1AFE FOREIGN KEY (goal_id) REFERENCES goal (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_4FAC8382667D1AFE ON milestone (goal_id)');
        $this->addSql('CREATE TABLE user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles CLOB NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL ON user (email)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE goal');
        $this->addSql('DROP TABLE measurement');
        $this->addSql('DROP TABLE measurement_category');
        $this->addSql('DROP TABLE milestone');
        $this->addSql('DROP TABLE user');
    }
}
