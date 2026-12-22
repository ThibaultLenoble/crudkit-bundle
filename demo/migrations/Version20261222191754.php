<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222191754 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE core_api_token (id UUID NOT NULL, createdAt TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, name VARCHAR(100) NOT NULL, tokenHash VARCHAR(64) NOT NULL, expiresAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_34C2C5CFE5C96920 ON core_api_token (tokenHash)');
        $this->addSql('CREATE INDEX IDX_34C2C5CFA76ED395 ON core_api_token (user_id)');
        $this->addSql('ALTER TABLE core_api_token ADD CONSTRAINT FK_34C2C5CFA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE core_api_token DROP CONSTRAINT FK_34C2C5CFA76ED395');
        $this->addSql('DROP TABLE core_api_token');
    }
}
