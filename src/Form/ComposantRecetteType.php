<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;
use App\Entity\ArticleStock;

final class ComposantRecetteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('article', EntityType::class, [
                'class' => ArticleStock::class,
                'label' => 'Composant',
                'placeholder' => 'Choisir un article',
                'choice_label' => static fn (ArticleStock $article): string => $article->getNom().' ('.$article->getUniteReference()->value.')',
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('a')
                    ->orderBy('a.nom', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un article.')],
            ])
            ->add('quantite', DecimalType::class, ['label' => 'Quantité dans l’unité de référence']);
    }
}
