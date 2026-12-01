<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;
use App\Entity\Plat;
use Symfony\Component\Form\Extension\Core\Type\TextType;

final class CompositionMenuType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('plat', EntityType::class, [
                'class' => Plat::class,
                'choice_label' => 'nom',
                'label' => 'Plat',
                'placeholder' => 'Choisir un plat',
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('p')->orderBy('p.nom', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un plat.')],
            ])
            ->add('quantite', TextType::class, [
                'label' => 'Portions',
                'attr' => ['inputmode' => 'numeric'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Saisissez le nombre de portions.'),
                    new Assert\Regex(pattern: '/\A[1-9]\d{0,9}\z/', message: 'Saisissez un nombre entier strictement positif.'),
                    new Assert\Range(min: 1, max: 2147483647),
                ],
            ]);
    }
}
