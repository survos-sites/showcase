<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261122093821 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Site: denormalized component fields, running flag and screenshot timestamp for search facets';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE site ADD name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE site ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site ADD composer_name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE site ADD tags JSON DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE site ADD license VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE site ADD minimum_stability VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE site ADD deprecated BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE site ADD running BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE site ADD screenshot_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE site DROP name');
        $this->addSql('ALTER TABLE site DROP description');
        $this->addSql('ALTER TABLE site DROP composer_name');
        $this->addSql('ALTER TABLE site DROP tags');
        $this->addSql('ALTER TABLE site DROP license');
        $this->addSql('ALTER TABLE site DROP minimum_stability');
        $this->addSql('ALTER TABLE site DROP deprecated');
        $this->addSql('ALTER TABLE site DROP running');
        $this->addSql('ALTER TABLE site DROP screenshot_at');
    }
}
