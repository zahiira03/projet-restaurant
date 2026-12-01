<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use App\Entity\ArticleStock;
use App\Enum\TypeArticleStock;
use App\Enum\UniteAchat;

final class LigneAchatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('article', EntityType::class, [
                'class' => ArticleStock::class,
                'label' => 'Ingrédient',
                'placeholder' => 'Choisir un article',
                'choice_label' => static fn (ArticleStock $article): string => $article->getNom().' ('.$article->getUniteReference()->value.')',
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('a')
                    ->where('a.type = :type')->setParameter('type', TypeArticleStock::INGREDIENT)
                    ->orderBy('a.nom', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un article.')],
            ])
            ->add('quantite', DecimalType::class, ['label' => 'Quantité achetée'])
            ->add('unite', EnumType::class, [
                'class' => UniteAchat::class,
                'label' => 'Unité d’achat',
                'constraints' => [new Assert\NotNull(message: 'Sélectionnez une unité.')],
            ])
            ->add('montant', DecimalType::class, [
                'label' => 'Montant de la ligne (DH)', 'entiers' => 8, 'decimales' => 2, 'positif' => false,
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            $article = $form->get('article')->getData();
            $unite = $form->get('unite')->getData();
            if ($article !== null && $unite !== null && $unite->uniteReference() !== $article->getUniteReference()) {
                $form->get('unite')->addError(new FormError('Cette unité d’achat est incompatible avec l’ingrédient.'));
            }
        });
    }
}
