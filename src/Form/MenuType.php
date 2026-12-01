<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MenuType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du menu',
                'constraints' => [new Assert\NotBlank(message: 'Saisissez un nom.'), new Assert\Length(max: 150)],
            ])
            ->add('prix', DecimalType::class, [
                'label' => 'Prix du menu (DH)', 'entiers' => 8, 'decimales' => 2, 'positif' => false,
            ])
            ->add('composition', CollectionType::class, [
                'label' => 'Composition du menu',
                'entry_type' => CompositionMenuType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'error_bubbling' => false,
                'constraints' => [new Assert\Count(min: 1, minMessage: 'Ajoutez au moins une ligne.')],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $plats = [];
            foreach ($event->getForm()->get('composition') as $ligne) {
                $id = $ligne->get('plat')->getData()?->getId();
                if ($id === null) {
                    continue;
                }

                if (isset($plats[$id])) {
                    $ligne->get('plat')->addError(new FormError('Ce plat figure déjà dans le menu.'));
                }

                $plats[$id] = true;
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'MenuType']);
    }
}
