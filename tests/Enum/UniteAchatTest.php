<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\UniteAchat;
use App\Enum\UniteReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UniteAchatTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConvertitSansPerte(UniteAchat $source, string $quantite, UniteReference $cible, string $attendu): void
    {
        self::assertSame($attendu, $source->convertirQuantite($quantite, $cible));
    }

    public static function conversions(): iterable
    {
        yield 'kg en g' => [UniteAchat::KG, '5', UniteReference::G, '5000.000'];
        yield 'litre avec fraction' => [UniteAchat::L, '1.025', UniteReference::ML, '1025.000'];
        yield 'millilitre inchangé' => [UniteAchat::ML, '0.125', UniteReference::ML, '0.125'];
        yield 'gramme inchangé' => [UniteAchat::G, '2.75', UniteReference::G, '2.750'];
        yield 'pièce inchangée' => [UniteAchat::PIECE, '30', UniteReference::PIECE, '30.000'];
    }

    public function testRefuseUneUniteIncompatible(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('incompatible');
        UniteAchat::L->convertirQuantite('1', UniteReference::G);
    }

    public function testRefuseUneQuantiteNulle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UniteAchat::G->convertirQuantite('0.000', UniteReference::G);
    }
}
