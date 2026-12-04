<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ArticleStock;
use App\Enum\UniteReference;
use App\Entity\CategorieIngredient;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class IngredientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $uniteVerrouillee = $options['unite_verrouillee'];
        $builder
            ->add('categorie', EntityType::class, [
                'class' => CategorieIngredient::class,
                'label' => 'Catégorie',
                'choice_label' => 'nom',
                'placeholder' => 'Sans catégorie',
                'required' => false,
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom de l’ingrédient',
                'constraints' => [
                    new Assert\NotBlank(message: 'Saisissez un nom.'),
                    new Assert\Length(max: 150, maxMessage: 'Le nom doit contenir au maximum {{ limit }} caractères.'),
                ],
            ])
            ->add('seuilReapprovisionnement', TextType::class, [
                'label' => 'Seuil de réapprovisionnement',
                'help' => 'Indiquez une quantité dans l’unité sélectionnée (1 kg = 1 000 g). Laissez vide pour désactiver les suggestions.',
                'required' => false,
                'attr' => ['inputmode' => 'decimal'],
                'constraints' => [new Assert\Regex(
                    pattern: ArticleStock::FORMAT_SEUIL,
                    message: 'Saisissez une quantité positive ou nulle avec au plus trois décimales et un point comme séparateur.',
                )],
            ])
            ->add('codeBarre', TextType::class, [
                'label' => 'Code-barres du produit acheté',
                'help' => 'EAN-13, EAN-8, UPC ou GTIN-14, pour lire les allergènes sur Open Food Facts. Vide pour un produit frais.',
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
                'constraints' => [new Assert\Callback(static function (?string $code, ExecutionContextInterface $context): void {
                    if ($code !== null && trim($code) !== '' && !ArticleStock::estCodeBarreValide(trim($code))) {
                        $context->addViolation('Ce code-barres est invalide : vérifiez le nombre de chiffres et la clé de contrôle.');
                    }
                })],
            ])
            ->add('uniteReference', EnumType::class, [
                'class' => UniteReference::class,
                'label' => 'Unité de référence',
                'choices' => $uniteVerrouillee === null ? UniteReference::cases() : [$uniteVerrouillee],
                'choice_label' => static fn (UniteReference $unite): string => match ($unite) {
                    UniteReference::G => 'Gramme (g)',
                    UniteReference::ML => 'Millilitre (ml)',
                    UniteReference::PIECE => 'Pièce',
                },
                'placeholder' => $uniteVerrouillee === null ? 'Choisir une unité' : false,
                'required' => $uniteVerrouillee === null,
                'help' => $uniteVerrouillee === null ? null : 'Unité verrouillée. '.$options['raison_verrouillage'],
                'invalid_message' => $uniteVerrouillee === null ? 'Sélectionnez une unité valide.' : 'Cette unité ne peut pas être modifiée. '.$options['raison_verrouillage'],
                'constraints' => $uniteVerrouillee === null ? [new Assert\NotNull(message: 'Sélectionnez une unité.')] : [],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'unite_verrouillee' => null,
            'raison_verrouillage' => null,
            'csrf_protection' => true,
            'csrf_token_id' => 'admin_ingredient',
        ]);
        $resolver->setAllowedTypes('unite_verrouillee', ['null', UniteReference::class]);
        $resolver->setAllowedTypes('raison_verrouillage', ['null', 'string']);
    }
}
