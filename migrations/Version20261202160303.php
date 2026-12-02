<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202160303 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les catégories facultatives des plats et des ingrédients.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE categorie_ingredient (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, UNIQUE INDEX UNIQ_F566B2DC6C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE categorie_plat (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, UNIQUE INDEX UNIQ_571125506C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE article_stock ADD categorie_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE article_stock ADD CONSTRAINT FK_3C812471BCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie_ingredient (id)');
        $this->addSql('CREATE INDEX IDX_3C812471BCF5E72D ON article_stock (categorie_id)');
        $this->addSql('ALTER TABLE plat ADD categorie_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE plat ADD CONSTRAINT FK_2038A207BCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie_plat (id)');
        $this->addSql('CREATE INDEX IDX_2038A207BCF5E72D ON plat (categorie_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_stock DROP FOREIGN KEY FK_3C812471BCF5E72D');
        $this->addSql('DROP INDEX IDX_3C812471BCF5E72D ON article_stock');
        $this->addSql('ALTER TABLE article_stock DROP categorie_id');
        $this->addSql('ALTER TABLE plat DROP FOREIGN KEY FK_2038A207BCF5E72D');
        $this->addSql('DROP INDEX IDX_2038A207BCF5E72D ON plat');
        $this->addSql('ALTER TABLE plat DROP categorie_id');
        $this->addSql('DROP TABLE categorie_ingredient');
        $this->addSql('DROP TABLE categorie_plat');
    }
}
