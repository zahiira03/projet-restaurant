<?php

declare(strict_types=1);

namespace App\OpenFoodFacts;

/** Le service ne répond pas, répond en erreur ou renvoie une réponse illisible. */
final class OpenFoodFactsIndisponible extends \RuntimeException
{
}
