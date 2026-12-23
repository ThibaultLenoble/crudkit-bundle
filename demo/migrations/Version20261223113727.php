<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261223113727 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'snake_case columns: renamed, the data is kept';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_88bdf3e945d404eb');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN createdat TO created_at');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN passwordresethash TO password_reset_hash');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN passwordresetexpiresat TO password_reset_expires_at');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN totpsecret TO totp_secret');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN backupcodehashes TO backup_code_hashes');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN sessionstamp TO session_stamp');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9F36413D1 ON app_user (password_reset_hash)');
        $this->addSql('ALTER INDEX idx_ff3a7b975e237e06 RENAME TO IDX_64C19C15E237E06');
        $this->addSql('DROP INDEX uniq_34c2c5cfe5c96920');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN createdat TO created_at');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN tokenhash TO token_hash');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN expiresat TO expires_at');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_34C2C5CFB3BC57DA ON core_api_token (token_hash)');
        $this->addSql('DROP INDEX core_audit_log_entity');
        $this->addSql('DROP INDEX core_audit_log_occurred_at');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN occurredat TO occurred_at');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entitytype TO entity_type');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entityid TO entity_id');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entitylabel TO entity_label');
        $this->addSql('CREATE INDEX core_audit_log_entity ON core_audit_log (entity_type, entity_id)');
        $this->addSql('CREATE INDEX core_audit_log_occurred_at ON core_audit_log (occurred_at)');
        $this->addSql('DROP INDEX idx_784fec5f91161a88');
        $this->addSql('DROP INDEX idx_784fec5f2392a156');
        $this->addSql('DROP INDEX idx_784fec5f32d6f31d');
        // Renamed, not dropped and added: the rows keep their names
        $this->addSql('ALTER TABLE customer RENAME COLUMN firstname TO first_name');
        $this->addSql('ALTER TABLE customer RENAME COLUMN lastname TO last_name');
        $this->addSql('ALTER TABLE customer RENAME COLUMN birthdate TO birth_date');
        $this->addSql('CREATE INDEX IDX_81398E09C808BA5A ON customer (last_name)');
        $this->addSql('CREATE INDEX IDX_81398E09A9D1C132 ON customer (first_name)');
        $this->addSql('CREATE INDEX IDX_81398E09E534D45A ON customer (birth_date)');
        $this->addSql('ALTER INDEX idx_784fec5fe7927c74 RENAME TO IDX_81398E09E7927C74');
        $this->addSql('ALTER INDEX idx_784fec5f7e8585c8 RENAME TO IDX_81398E097E8585C8');
        $this->addSql('ALTER INDEX idx_1cf73d315e237e06 RENAME TO IDX_D34A04AD5E237E06');
        $this->addSql('ALTER INDEX idx_1cf73d31cac822d9 RENAME TO IDX_D34A04ADCAC822D9');
        $this->addSql('ALTER INDEX idx_1cf73d314b365660 RENAME TO IDX_D34A04AD4B365660');
        $this->addSql('ALTER INDEX idx_1cf73d314b1efc02 RENAME TO IDX_D34A04AD4B1EFC02');
        $this->addSql('ALTER INDEX idx_1cf73d3112469de2 RENAME TO IDX_D34A04AD12469DE2');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_88BDF3E9F36413D1');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN created_at TO createdat');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN password_reset_hash TO passwordresethash');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN password_reset_expires_at TO passwordresetexpiresat');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN totp_secret TO totpsecret');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN backup_code_hashes TO backupcodehashes');
        $this->addSql('ALTER TABLE app_user RENAME COLUMN session_stamp TO sessionstamp');
        $this->addSql('CREATE UNIQUE INDEX uniq_88bdf3e945d404eb ON app_user (passwordresethash)');
        $this->addSql('ALTER INDEX idx_64c19c15e237e06 RENAME TO idx_ff3a7b975e237e06');
        $this->addSql('DROP INDEX UNIQ_34C2C5CFB3BC57DA');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN created_at TO createdat');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN token_hash TO tokenhash');
        $this->addSql('ALTER TABLE core_api_token RENAME COLUMN expires_at TO expiresat');
        $this->addSql('CREATE UNIQUE INDEX uniq_34c2c5cfe5c96920 ON core_api_token (tokenhash)');
        $this->addSql('DROP INDEX core_audit_log_occurred_at');
        $this->addSql('DROP INDEX core_audit_log_entity');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN occurred_at TO occurredat');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entity_type TO entitytype');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entity_id TO entityid');
        $this->addSql('ALTER TABLE core_audit_log RENAME COLUMN entity_label TO entitylabel');
        $this->addSql('CREATE INDEX core_audit_log_occurred_at ON core_audit_log (occurredat)');
        $this->addSql('CREATE INDEX core_audit_log_entity ON core_audit_log (entitytype, entityid)');
        $this->addSql('DROP INDEX IDX_81398E09C808BA5A');
        $this->addSql('DROP INDEX IDX_81398E09A9D1C132');
        $this->addSql('DROP INDEX IDX_81398E09E534D45A');
        $this->addSql('ALTER TABLE customer RENAME COLUMN first_name TO firstname');
        $this->addSql('ALTER TABLE customer RENAME COLUMN last_name TO lastname');
        $this->addSql('ALTER TABLE customer RENAME COLUMN birth_date TO birthdate');
        $this->addSql('CREATE INDEX idx_784fec5f91161a88 ON customer (lastname)');
        $this->addSql('CREATE INDEX idx_784fec5f2392a156 ON customer (firstname)');
        $this->addSql('CREATE INDEX idx_784fec5f32d6f31d ON customer (birthdate)');
        $this->addSql('ALTER INDEX idx_81398e097e8585c8 RENAME TO idx_784fec5f7e8585c8');
        $this->addSql('ALTER INDEX idx_81398e09e7927c74 RENAME TO idx_784fec5fe7927c74');
        $this->addSql('ALTER INDEX idx_d34a04ad4b1efc02 RENAME TO idx_1cf73d314b1efc02');
        $this->addSql('ALTER INDEX idx_d34a04ad5e237e06 RENAME TO idx_1cf73d315e237e06');
        $this->addSql('ALTER INDEX idx_d34a04adcac822d9 RENAME TO idx_1cf73d31cac822d9');
        $this->addSql('ALTER INDEX idx_d34a04ad4b365660 RENAME TO idx_1cf73d314b365660');
        $this->addSql('ALTER INDEX idx_d34a04ad12469de2 RENAME TO idx_1cf73d3112469de2');
    }
}
