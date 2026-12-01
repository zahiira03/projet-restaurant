<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201024214 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les fournisseurs, les achats, les fabrications, les inventaires, les réservations et les mouvements de stock.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE achat (id INT AUTO_INCREMENT NOT NULL, date_achat DATETIME NOT NULL, statut VARCHAR(12) NOT NULL, date_reception DATETIME DEFAULT NULL, fournisseur_id INT NOT NULL, INDEX IDX_26A98456670C757F (fournisseur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE fabrication (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, quantite_reellement_produite NUMERIC(12, 3) NOT NULL, recette_id INT NOT NULL, INDEX IDX_AE0B6B7A89312FE9 (recette_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE fournisseur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, contact VARCHAR(255) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE inventaire (id INT AUTO_INCREMENT NOT NULL, date_comptage DATETIME NOT NULL, statut VARCHAR(10) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE ligne_achat (id INT AUTO_INCREMENT NOT NULL, quantite_achetee NUMERIC(12, 3) NOT NULL, unite_achat VARCHAR(5) NOT NULL, montant_achat NUMERIC(10, 2) NOT NULL, achat_id INT NOT NULL, article_id INT NOT NULL, INDEX IDX_25056E66FE95D117 (achat_id), INDEX IDX_25056E667294869C (article_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE ligne_inventaire (id INT AUTO_INCREMENT NOT NULL, quantite_theorique NUMERIC(12, 3) NOT NULL, quantite_physique NUMERIC(12, 3) NOT NULL, inventaire_id INT NOT NULL, article_id INT NOT NULL, UNIQUE INDEX uniq_inventaire_article (inventaire_id, article_id), INDEX IDX_D025CEFDCE430A85 (inventaire_id), INDEX IDX_D025CEFD7294869C (article_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE mouvement_stock (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, type VARCHAR(25) NOT NULL, variation_quantite NUMERIC(12, 3) NOT NULL, cout_unitaire NUMERIC(14, 6) DEFAULT NULL, motif_perte VARCHAR(255) DEFAULT NULL, article_id INT NOT NULL, ligne_achat_id INT DEFAULT NULL, fabrication_id INT DEFAULT NULL, ligne_inventaire_id INT DEFAULT NULL, reservation_stock_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_61E2C8EBA10FC021 (ligne_achat_id), UNIQUE INDEX UNIQ_61E2C8EBC5200BE4 (ligne_inventaire_id), UNIQUE INDEX UNIQ_61E2C8EB90788304 (reservation_stock_id), INDEX IDX_61E2C8EB7294869C (article_id), INDEX IDX_61E2C8EB2EFC43FC (fabrication_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE reservation_stock (id INT AUTO_INCREMENT NOT NULL, quantite_reservee NUMERIC(12, 3) NOT NULL, statut VARCHAR(10) NOT NULL, plat_commande_id INT NOT NULL, article_id INT NOT NULL, UNIQUE INDEX uniq_reservation_portion_article (plat_commande_id, article_id), INDEX IDX_84986C7F80B36C3 (plat_commande_id), INDEX IDX_84986C77294869C (article_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE achat ADD CONSTRAINT FK_26A98456670C757F FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id)');
        $this->addSql('ALTER TABLE fabrication ADD CONSTRAINT FK_AE0B6B7A89312FE9 FOREIGN KEY (recette_id) REFERENCES recette (id)');
        $this->addSql('ALTER TABLE ligne_achat ADD CONSTRAINT FK_25056E66FE95D117 FOREIGN KEY (achat_id) REFERENCES achat (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ligne_achat ADD CONSTRAINT FK_25056E667294869C FOREIGN KEY (article_id) REFERENCES article_stock (id)');
        $this->addSql('ALTER TABLE ligne_inventaire ADD CONSTRAINT FK_D025CEFDCE430A85 FOREIGN KEY (inventaire_id) REFERENCES inventaire (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ligne_inventaire ADD CONSTRAINT FK_D025CEFD7294869C FOREIGN KEY (article_id) REFERENCES article_stock (id)');
        $this->addSql('ALTER TABLE mouvement_stock ADD CONSTRAINT FK_61E2C8EB7294869C FOREIGN KEY (article_id) REFERENCES article_stock (id)');
        $this->addSql('ALTER TABLE mouvement_stock ADD CONSTRAINT FK_61E2C8EBA10FC021 FOREIGN KEY (ligne_achat_id) REFERENCES ligne_achat (id)');
        $this->addSql('ALTER TABLE mouvement_stock ADD CONSTRAINT FK_61E2C8EB2EFC43FC FOREIGN KEY (fabrication_id) REFERENCES fabrication (id)');
        $this->addSql('ALTER TABLE mouvement_stock ADD CONSTRAINT FK_61E2C8EBC5200BE4 FOREIGN KEY (ligne_inventaire_id) REFERENCES ligne_inventaire (id)');
        $this->addSql('ALTER TABLE mouvement_stock ADD CONSTRAINT FK_61E2C8EB90788304 FOREIGN KEY (reservation_stock_id) REFERENCES reservation_stock (id)');
        $this->addSql('ALTER TABLE reservation_stock ADD CONSTRAINT FK_84986C7F80B36C3 FOREIGN KEY (plat_commande_id) REFERENCES plat_commande (id)');
        $this->addSql('ALTER TABLE reservation_stock ADD CONSTRAINT FK_84986C77294869C FOREIGN KEY (article_id) REFERENCES article_stock (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE achat DROP FOREIGN KEY FK_26A98456670C757F');
        $this->addSql('ALTER TABLE fabrication DROP FOREIGN KEY FK_AE0B6B7A89312FE9');
        $this->addSql('ALTER TABLE ligne_achat DROP FOREIGN KEY FK_25056E66FE95D117');
        $this->addSql('ALTER TABLE ligne_achat DROP FOREIGN KEY FK_25056E667294869C');
        $this->addSql('ALTER TABLE ligne_inventaire DROP FOREIGN KEY FK_D025CEFDCE430A85');
        $this->addSql('ALTER TABLE ligne_inventaire DROP FOREIGN KEY FK_D025CEFD7294869C');
        $this->addSql('ALTER TABLE mouvement_stock DROP FOREIGN KEY FK_61E2C8EB7294869C');
        $this->addSql('ALTER TABLE mouvement_stock DROP FOREIGN KEY FK_61E2C8EBA10FC021');
        $this->addSql('ALTER TABLE mouvement_stock DROP FOREIGN KEY FK_61E2C8EB2EFC43FC');
        $this->addSql('ALTER TABLE mouvement_stock DROP FOREIGN KEY FK_61E2C8EBC5200BE4');
        $this->addSql('ALTER TABLE mouvement_stock DROP FOREIGN KEY FK_61E2C8EB90788304');
        $this->addSql('ALTER TABLE reservation_stock DROP FOREIGN KEY FK_84986C7F80B36C3');
        $this->addSql('ALTER TABLE reservation_stock DROP FOREIGN KEY FK_84986C77294869C');
        $this->addSql('DROP TABLE achat');
        $this->addSql('DROP TABLE fabrication');
        $this->addSql('DROP TABLE fournisseur');
        $this->addSql('DROP TABLE inventaire');
        $this->addSql('DROP TABLE ligne_achat');
        $this->addSql('DROP TABLE ligne_inventaire');
        $this->addSql('DROP TABLE mouvement_stock');
        $this->addSql('DROP TABLE reservation_stock');
    }
}
