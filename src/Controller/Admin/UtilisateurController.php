<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_GERANT')]
final class UtilisateurController extends AbstractController
{
    #[Route('/admin/utilisateurs', name: 'admin_utilisateurs', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'creer_employe'])
            ->add('nom', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)]])
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 254), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)],
            ])
            ->add('role', ChoiceType::class, [
                'label' => 'Rôle',
                'choices' => ['Serveur' => RoleUtilisateur::SERVEUR, 'Cuisine' => RoleUtilisateur::CUISINE],
                'choice_value' => static fn (?RoleUtilisateur $role): string => $role?->value ?? '',
                'constraints' => [new Assert\NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = Utilisateur::normaliserEmail($form->get('email')->getData());
            if ($em->getRepository(Utilisateur::class)->count(['email' => $email]) > 0) {
                $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));
            } else {
                $compte = new Utilisateur($form->get('nom')->getData(), $form->get('role')->getData());
                $temporaire = bin2hex(random_bytes(16));
                $compte->activerConnexion($email, $hasher->hashPassword($compte, $temporaire), temporaire: true);
                $em->persist($compte);

                try {
                    $em->flush();

                    $response = $this->render('admin/utilisateur_cree.html.twig', [
                        'titre' => 'Compte créé', 'email' => $email, 'temporaire' => $temporaire,
                    ], new Response(status: Response::HTTP_CREATED));
                    $response->setPrivate()->setMaxAge(0)->headers->addCacheControlDirective('no-store');

                    return $response;
                } catch (UniqueConstraintViolationException) {
                    $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));
                }
            }
        }

        return $this->render('admin/utilisateurs.html.twig', ['titre' => 'Utilisateurs', 'form' => $form]);
    }
}
