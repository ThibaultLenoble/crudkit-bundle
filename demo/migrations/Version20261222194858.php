<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222194858 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE Category (id UUID NOT NULL, name VARCHAR(100) NOT NULL, description TEXT DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FF3A7B975E237E06 ON Category (name)');
        $this->addSql('CREATE TABLE Customer (id UUID NOT NULL, firstName VARCHAR(100) NOT NULL, lastName VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, birthDate DATE DEFAULT NULL, newsletter BOOLEAN NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_784FEC5F91161A88 ON Customer (lastName)');
        $this->addSql('CREATE INDEX IDX_784FEC5FE7927C74 ON Customer (email)');
        $this->addSql('CREATE INDEX IDX_784FEC5F2392A156 ON Customer (firstName)');
        $this->addSql('CREATE TABLE Product (id UUID NOT NULL, name VARCHAR(120) NOT NULL, description TEXT DEFAULT NULL, price NUMERIC(12, 2) NOT NULL, stock INT NOT NULL, active BOOLEAN NOT NULL, category_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_1CF73D315E237E06 ON Product (name)');
        $this->addSql('CREATE INDEX IDX_1CF73D31CAC822D9 ON Product (price)');
        $this->addSql('CREATE INDEX IDX_1CF73D314B365660 ON Product (stock)');
        $this->addSql('CREATE INDEX IDX_1CF73D3112469DE2 ON Product (category_id)');
        $this->addSql('ALTER TABLE Product ADD CONSTRAINT FK_1CF73D3112469DE2 FOREIGN KEY (category_id) REFERENCES Category (id) NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE Product DROP CONSTRAINT FK_1CF73D3112469DE2');
        $this->addSql('DROP TABLE Category');
        $this->addSql('DROP TABLE Customer');
        $this->addSql('DROP TABLE Product');
    }
}
