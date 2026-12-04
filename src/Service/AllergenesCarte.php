<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ArticleStock;
use App\Entity\Menu;
use App\Entity\Plat;
use App\Entity\Recette;
use App\Enum\Allergene;
use App\Enum\TypeArticleStock;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Allergènes d’un plat ou d’un menu, déduits des ingrédients de la recette.
 * Une préparation de base (sauce, pâte, fond…) transmet les allergènes de sa propre recette.
 */
final class AllergenesCarte
{
    /** @var array<int, ResumeAllergenes> résumé par article, valable pour une requête */
    private array $parArticle = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function pourPlat(Plat $plat): ResumeAllergenes
    {
        return $this->pourRecette($plat->getRecette(), []);
    }

    public function pourMenu(Menu $menu): ResumeAllergenes
    {
        return $this->fusionner(array_map(
            fn ($composition): ResumeAllergenes => $this->pourPlat($composition->getPlat()),
            $menu->getComposition(),
        ));
    }

    /** @param array<int, true> $enCours préparations en cours d’exploration, contre les cycles */
    private function pourRecette(Recette $recette, array $enCours): ResumeAllergenes
    {
        return $this->fusionner(array_map(
            fn ($ligne): ResumeAllergenes => $this->pourArticle($ligne->getArticleConsomme(), $enCours),
            $recette->getLignes(),
        ));
    }

    /** @param array<int, true> $enCours */
    private function pourArticle(ArticleStock $article, array $enCours): ResumeAllergenes
    {
        $id = (int) $article->getId();
        if (isset($this->parArticle[$id])) {
            return $this->parArticle[$id];
        }

        if ($article->getType() === TypeArticleStock::INGREDIENT) {
            return $this->parArticle[$id] = new ResumeAllergenes(
                $article->getAllergenes(),
                $article->getStatutAllergenes()->estFiable() ? [] : [$article->getNom()],
            );
        }

        $recette = $this->em->getRepository(Recette::class)->findOneBy(['articleProduit' => $article]);
        if ($recette === null || isset($enCours[$id])) {
            // Sans recette (ou recette circulaire), on ne peut rien affirmer sur cette préparation.
            return new ResumeAllergenes([], [$article->getNom()]);
        }

        return $this->parArticle[$id] = $this->pourRecette($recette, $enCours + [$id => true]);
    }

    /** @param list<ResumeAllergenes> $resumes */
    private function fusionner(array $resumes): ResumeAllergenes
    {
        $allergenes = $aVerifier = [];
        foreach ($resumes as $resume) {
            array_push($allergenes, ...$resume->allergenes);
            array_push($aVerifier, ...$resume->ingredientsAVerifier);
        }

        $aVerifier = array_values(array_unique($aVerifier));
        sort($aVerifier);

        return new ResumeAllergenes(Allergene::trier($allergenes), $aVerifier);
    }
}
