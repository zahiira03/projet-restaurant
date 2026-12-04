<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Allergene;

final readonly class ResumeAllergenes
{
    /**
     * @param list<Allergene> $allergenes            allergènes connus, triés et sans doublon
     * @param list<string>    $ingredientsAVerifier  ingrédients dont l’information n’est pas fiable
     */
    public function __construct(
        public array $allergenes,
        public array $ingredientsAVerifier,
    ) {
    }

    /** Vrai seulement si chaque ingrédient a une information fiable : on peut alors afficher la liste comme complète. */
    public function estComplet(): bool
    {
        return $this->ingredientsAVerifier === [];
    }

    /** @return list<string> */
    public function libelles(): array
    {
        return array_map(static fn (Allergene $a): string => $a->libelle(), $this->allergenes);
    }
}
