<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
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
    public function index(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        UtilisateurRepository $utilisateurs,
    ): Response {
        $recherche = trim($request->query->getString('q'));
        $role = RoleUtilisateur::tryFrom($request->query->getString('role'));
        $etat = $request->query->getString('statut');
        $actif = match ($etat) {
            'actif' => true,
            'inactif' => false,
            default => null,
        };
        $filtres = ['q' => $recherche, 'role' => $role?->value, 'statut' => $actif === null ? null : $etat];
        $resultats = $utilisateurs->rechercher($recherche, $role, $actif, $request->query->getInt('page', 1));
        $totalComptes = $utilisateurs->count();
        $comptesActifs = $utilisateurs->count(['actif' => true]);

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
            if ($utilisateurs->count(['email' => $email]) > 0) {
                $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));
            } else {
                $compte = new Utilisateur($form->get('nom')->getData(), $form->get('role')->getData());
                $temporaire = bin2hex(random_bytes(16));
                $compte->activerConnexion($email, $hasher->hashPassword($compte, $temporaire), temporaire: true);
                $em->persist($compte);

                try {
                    $em->flush();

                    return $this->afficherMotDePasse('Compte créé', $email, $temporaire, Response::HTTP_CREATED);
                } catch (UniqueConstraintViolationException) {
                    $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));
                }
            }
        }

        return $this->render('admin/utilisateurs/index.html.twig', compact('form', 'filtres', 'resultats', 'totalComptes', 'comptesActifs') + ['titre' => 'Utilisateurs']);
    }

    #[Route('/admin/utilisateurs/{id}/desactiver', name: 'admin_utilisateurs_desactiver', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function desactiver(int $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierJeton($request, 'desactiver_employe_'.$id);
        $em->wrapInTransaction(function () use ($em, $id): void {
            $this->verrouillerEmploye($em, $id)->desactiver();
        });

        $this->addFlash('success', 'Compte désactivé.');

        return $this->redirectToRoute('admin_utilisateurs', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/{id}/reinitialiser', name: 'admin_utilisateurs_reinitialiser', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reinitialiser(int $id, Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $this->verifierJeton($request, 'reinitialiser_employe_'.$id);
        [$email, $temporaire] = $em->wrapInTransaction(function () use ($em, $id, $hasher): array {
            $compte = $this->verrouillerEmploye($em, $id);
            if (!$compte->estActif()) {
                throw $this->createAccessDeniedException('Seul un compte employé actif peut être réinitialisé.');
            }

            $temporaire = bin2hex(random_bytes(16));
            $compte->reinitialiserMotDePasse($hasher->hashPassword($compte, $temporaire), temporaire: true);

            return [$compte->getUserIdentifier(), $temporaire];
        });

        return $this->afficherMotDePasse('Mot de passe réinitialisé', $email, $temporaire);
    }

    private function verifierJeton(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function verrouillerEmploye(EntityManagerInterface $em, int $id): Utilisateur
    {
        $compte = $em->find(Utilisateur::class, $id, LockMode::PESSIMISTIC_WRITE);
        if ($compte === null || !in_array($compte->getRole(), [RoleUtilisateur::SERVEUR, RoleUtilisateur::CUISINE], true)) {
            throw $this->createNotFoundException('Compte employé introuvable.');
        }

        return $compte;
    }

    private function afficherMotDePasse(string $titre, string $email, #[\SensitiveParameter] string $temporaire, int $statut = Response::HTTP_OK): Response
    {
        $response = $this->render('admin/utilisateurs/utilisateur_cree.html.twig', compact('titre', 'email', 'temporaire'), new Response(status: $statut));
        $response->setPrivate()->setMaxAge(0)->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
