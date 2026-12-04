<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204105816 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rattache les ingrédients à un code-barres Open Food Facts et conserve leurs allergènes.';
    }

    public function up(Schema $schema): void
    {
        // La colonne JSON est d’abord nullable pour remplir les lignes existantes avec une liste vide.
        $this->addSql('ALTER TABLE article_stock ADD code_barre VARCHAR(14) DEFAULT NULL, ADD allergenes JSON DEFAULT NULL, ADD statut_allergenes VARCHAR(15) DEFAULT \'NON_RENSEIGNE\' NOT NULL, ADD produit_open_food_facts VARCHAR(255) DEFAULT NULL, ADD allergenes_mis_ajour_le DATETIME DEFAULT NULL, ADD motif_verification_allergenes VARCHAR(255) DEFAULT NULL');
        $this->addSql('UPDATE article_stock SET allergenes = JSON_ARRAY()');
        $this->addSql('ALTER TABLE article_stock MODIFY allergenes JSON NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3C8124713DBB6887 ON article_stock (code_barre)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_3C8124713DBB6887 ON article_stock');
        $this->addSql('ALTER TABLE article_stock DROP code_barre, DROP allergenes, DROP statut_allergenes, DROP produit_open_food_facts, DROP allergenes_mis_ajour_le, DROP motif_verification_allergenes');
    }
}
