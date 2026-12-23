<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261223105552 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Activity log of the bundle';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE core_audit_log (id UUID NOT NULL, occurredAt TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, action VARCHAR(20) NOT NULL, actor VARCHAR(180) DEFAULT NULL, entityType VARCHAR(60) DEFAULT NULL, entityId VARCHAR(64) DEFAULT NULL, entityLabel VARCHAR(255) DEFAULT NULL, changes JSON DEFAULT NULL, ip VARCHAR(45) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX core_audit_log_occurred_at ON core_audit_log (occurredAt)');
        $this->addSql('CREATE INDEX core_audit_log_action ON core_audit_log (action)');
        $this->addSql('CREATE INDEX core_audit_log_actor ON core_audit_log (actor)');
        $this->addSql('CREATE INDEX core_audit_log_entity ON core_audit_log (entityType, entityId)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE core_audit_log');
    }
}
