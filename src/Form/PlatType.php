<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\CategoriePlat;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PlatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('categorie', EntityType::class, [
                'class' => CategoriePlat::class,
                'label' => 'Catégorie',
                'choice_label' => 'nom',
                'placeholder' => 'Sans catégorie',
                'required' => false,
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom du plat',
                'constraints' => [new Assert\NotBlank(message: 'Saisissez un nom.'), new Assert\Length(max: 150)],
            ])
            ->add('prix', DecimalType::class, [
                'label' => 'Prix du plat (DH)', 'entiers' => 8, 'decimales' => 2, 'positif' => false,
            ])
            ->add('composants', CollectionType::class, [
                'label' => 'Composants de la recette',
                'entry_type' => ComposantRecetteType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'error_bubbling' => false,
                'constraints' => [new Assert\Count(min: 1, minMessage: 'Ajoutez au moins une ligne.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'PlatType']);
    }
}
