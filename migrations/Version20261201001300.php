<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201001300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée les utilisateurs, les commandes, leurs lignes et les portions commandées.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE utilisateur (
            id INT AUTO_INCREMENT NOT NULL,
            nom VARCHAR(150) NOT NULL,
            role VARCHAR(10) NOT NULL,
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE commande (
            id INT AUTO_INCREMENT NOT NULL,
            numero_table INT NOT NULL,
            date_creation DATETIME NOT NULL,
            statut VARCHAR(10) NOT NULL,
            saisie_par_id INT NOT NULL,
            INDEX IDX_6EEAA67DC74AC7FE (saisie_par_id),
            CONSTRAINT FK_6EEAA67DC74AC7FE FOREIGN KEY (saisie_par_id) REFERENCES utilisateur (id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE ligne_commande (
            id INT AUTO_INCREMENT NOT NULL,
            prix_facture NUMERIC(10, 2) NOT NULL,
            statut VARCHAR(24) NOT NULL,
            statut_cuisine VARCHAR(15) DEFAULT NULL,
            date_confirmation_cuisine DATETIME DEFAULT NULL,
            date_service DATETIME DEFAULT NULL,
            commande_id INT NOT NULL,
            INDEX IDX_3170B74B82EA2E54 (commande_id),
            CONSTRAINT FK_3170B74B82EA2E54 FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE CASCADE,
            plat_id INT DEFAULT NULL,
            INDEX IDX_3170B74BD73DB560 (plat_id),
            CONSTRAINT FK_3170B74BD73DB560 FOREIGN KEY (plat_id) REFERENCES plat (id),
            menu_id INT DEFAULT NULL,
            INDEX IDX_3170B74BCCD7E912 (menu_id),
            CONSTRAINT FK_3170B74BCCD7E912 FOREIGN KEY (menu_id) REFERENCES menu (id),
            CONSTRAINT chk_ligne_commande_offre CHECK ((plat_id IS NULL) <> (menu_id IS NULL)),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE plat_commande (
            id INT AUTO_INCREMENT NOT NULL,
            nom_plat_commande VARCHAR(150) NOT NULL,
            statut_cuisine VARCHAR(15) NOT NULL,
            prix_reference NUMERIC(10, 2) NOT NULL,
            part_prix_facture NUMERIC(10, 2) NOT NULL,
            cout_matiere_au_service NUMERIC(14, 6) DEFAULT NULL,
            ligne_commande_id INT NOT NULL,
            INDEX IDX_50038026E10FEE63 (ligne_commande_id),
            CONSTRAINT FK_50038026E10FEE63 FOREIGN KEY (ligne_commande_id) REFERENCES ligne_commande (id) ON DELETE CASCADE,
            plat_id INT NOT NULL,
            INDEX IDX_50038026D73DB560 (plat_id),
            CONSTRAINT FK_50038026D73DB560 FOREIGN KEY (plat_id) REFERENCES plat (id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plat_commande');
        $this->addSql('DROP TABLE ligne_commande');
        $this->addSql('DROP TABLE commande');
        $this->addSql('DROP TABLE utilisateur');
    }
}
