<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use App\Entity\Fournisseur;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AchatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fournisseur', EntityType::class, [
                'class' => Fournisseur::class,
                'choice_label' => 'nom',
                'placeholder' => 'Choisir un fournisseur',
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('f')->orderBy('f.nom', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez un fournisseur.')],
            ])
            ->add('date', DateType::class, [
                'label' => 'Date d’achat',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotNull(message: 'Saisissez une date.')],
            ])
            ->add('lignes', CollectionType::class, [
                'label' => 'Lignes d’achat',
                'entry_type' => LigneAchatType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'error_bubbling' => false,
                'constraints' => [new Assert\Count(min: 1, minMessage: 'Ajoutez au moins une ligne.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'AchatType']);
    }
}
