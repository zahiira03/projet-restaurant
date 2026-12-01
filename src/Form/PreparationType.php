<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use App\Enum\UniteReference;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PreparationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom de la préparation',
                'constraints' => [new Assert\NotBlank(message: 'Saisissez un nom.'), new Assert\Length(max: 150)],
            ]);
        if ($options['creation']) {
            $builder->add('uniteReference', EnumType::class, [
                'class' => UniteReference::class,
                'label' => 'Unité de référence du produit',
                'constraints' => [new Assert\NotNull(message: 'Sélectionnez une unité.')],
            ]);
        }

        $builder
            ->add('rendement', DecimalType::class, ['label' => 'Rendement prévu dans l’unité de référence'])
            ->add('composants', CollectionType::class, [
                'label' => 'Composants de la préparation',
                'entry_type' => ComposantRecetteType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'error_bubbling' => false,
                'constraints' => [new Assert\Count(min: 1, minMessage: 'Ajoutez au moins une ligne.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'PreparationType']);
        $resolver->setDefault('creation', true);
        $resolver->setAllowedTypes('creation', 'bool');
    }
}
