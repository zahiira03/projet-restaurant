<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée les articles de stock, les recettes, leurs composants et les plats.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE article_stock (
            id INT AUTO_INCREMENT NOT NULL,
            nom VARCHAR(150) NOT NULL,
            type VARCHAR(11) NOT NULL,
            unite_reference VARCHAR(5) NOT NULL,
            cout_moyen_pondere NUMERIC(14, 6) DEFAULT NULL,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE recette (
            id INT AUTO_INCREMENT NOT NULL,
            article_produit_id INT DEFAULT NULL,
            rendement_prevu NUMERIC(12, 3) DEFAULT NULL,
            UNIQUE INDEX UNIQ_49BB639033EDAF7A (article_produit_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_49BB639033EDAF7A FOREIGN KEY (article_produit_id) REFERENCES article_stock (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE ligne_recette (
            id INT AUTO_INCREMENT NOT NULL,
            recette_id INT NOT NULL,
            article_consomme_id INT NOT NULL,
            quantite NUMERIC(12, 3) NOT NULL,
            INDEX IDX_D6225DA989312FE9 (recette_id),
            INDEX IDX_D6225DA9936E306D (article_consomme_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_D6225DA989312FE9 FOREIGN KEY (recette_id) REFERENCES recette (id) ON DELETE CASCADE,
            CONSTRAINT FK_D6225DA9936E306D FOREIGN KEY (article_consomme_id) REFERENCES article_stock (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE plat (
            id INT AUTO_INCREMENT NOT NULL,
            recette_id INT NOT NULL,
            nom VARCHAR(150) NOT NULL,
            prix_carte NUMERIC(10, 2) NOT NULL,
            UNIQUE INDEX UNIQ_2038A20789312FE9 (recette_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_2038A20789312FE9 FOREIGN KEY (recette_id) REFERENCES recette (id)
        ) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plat');
        $this->addSql('DROP TABLE ligne_recette');
        $this->addSql('DROP TABLE recette');
        $this->addSql('DROP TABLE article_stock');
    }
}
