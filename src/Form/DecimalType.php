<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class DecimalType extends AbstractType
{
    public function getParent(): string
    {
        return TextType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn ($value) => $value,
            static fn ($value) => $value === null ? null : str_replace(',', '.', $value),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'entiers' => 9,
            'decimales' => 3,
            'positif' => true,
            'attr' => ['inputmode' => 'decimal'],
            'constraints' => static function (Options $options): array {
                $nonNul = $options['positif'] ? '(?=.*[1-9])' : '';
                $pattern = sprintf('/\A%s\d{1,%d}(?:\.\d{1,%d})?\z/', $nonNul, $options['entiers'], $options['decimales']);

                return [
                    new Assert\NotBlank(message: 'Saisissez une valeur.'),
                    new Assert\Regex(pattern: $pattern, message: 'Saisissez un nombre valide avec au plus '.$options['decimales'].' décimales.'),
                ];
            },
        ]);
    }
}
