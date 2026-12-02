<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$kernel = new Kernel('dev', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if ($db->fetchOne('SELECT DATABASE()') !== 'restaurant_demo') {
    throw new RuntimeException('Initialisation automatique réservée à restaurant_demo.');
}

if (in_array('--verifier-cible', $argv, true)) {
    exit(0);
}

foreach (['article_stock', 'utilisateur', 'commande', 'achat', 'inventaire', 'fabrication', 'plat', 'menu',
    'fournisseur', 'recette', 'categorie_plat', 'categorie_ingredient', 'mouvement_stock'] as $table) {
    if ($db->fetchOne('SELECT 1 FROM '.$table.' LIMIT 1') !== false) {
        exit(10);
    }
}
