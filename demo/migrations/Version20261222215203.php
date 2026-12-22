<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222215203 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE INDEX IDX_784FEC5F7E8585C8 ON customer (newsletter)');
        $this->addSql('CREATE INDEX IDX_784FEC5F32D6F31D ON customer (birthDate)');
        $this->addSql('CREATE INDEX IDX_1CF73D314B1EFC02 ON product (active)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX IDX_784FEC5F7E8585C8');
        $this->addSql('DROP INDEX IDX_784FEC5F32D6F31D');
        $this->addSql('DROP INDEX IDX_1CF73D314B1EFC02');
    }
}
