<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;
use App\Entity\ArticleStock;
use App\Enum\TypeArticleStock;

final class ComposantRecetteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('article', EntityType::class, [
                'class' => ArticleStock::class,
                'label' => 'Composant',
                'placeholder' => 'Choisir un article',
                'attr' => ['data-composant' => ''],
                'choice_attr' => static fn (ArticleStock $article): array => [
                    'data-categorie' => $article->getType() === TypeArticleStock::PREPARATION
                        ? 'preparations'
                        : (string) ($article->getCategorie()?->getId() ?? 'sans-categorie'),
                    'data-libelle-categorie' => $article->getCategorie()?->getNom() ?? '',
                    'data-unite' => $article->getUniteReference()->value,
                    'data-nom' => $article->getNom(),
                ],
                'choice_label' => static fn (ArticleStock $article): string => $article->getNom().' ('.$article->getUniteReference()->value.')',
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('a')
                    ->orderBy('a.nom', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un article.')],
            ])
            ->add('quantite', DecimalType::class, ['label' => 'Quantité dans l’unité de référence']);
    }
}
