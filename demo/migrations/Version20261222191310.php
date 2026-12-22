<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222191310 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_user ADD passwordResetHash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD passwordResetExpiresAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E945D404EB ON app_user (passwordResetHash)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_88BDF3E945D404EB');
        $this->addSql('ALTER TABLE app_user DROP passwordResetHash');
        $this->addSql('ALTER TABLE app_user DROP passwordResetExpiresAt');
    }
}
