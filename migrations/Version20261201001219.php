<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201001219 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE composition_menu (id INT AUTO_INCREMENT NOT NULL, quantite INT NOT NULL, menu_id INT NOT NULL, plat_id INT NOT NULL, UNIQUE INDEX uniq_composition_menu_plat (menu_id, plat_id), INDEX IDX_B04A5963CCD7E912 (menu_id), INDEX IDX_B04A5963D73DB560 (plat_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE menu (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, prix_menu NUMERIC(10, 2) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE composition_menu ADD CONSTRAINT FK_B04A5963CCD7E912 FOREIGN KEY (menu_id) REFERENCES menu (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE composition_menu ADD CONSTRAINT FK_B04A5963D73DB560 FOREIGN KEY (plat_id) REFERENCES plat (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE composition_menu DROP FOREIGN KEY FK_B04A5963CCD7E912');
        $this->addSql('ALTER TABLE composition_menu DROP FOREIGN KEY FK_B04A5963D73DB560');
        $this->addSql('DROP TABLE composition_menu');
        $this->addSql('DROP TABLE menu');
    }
}
