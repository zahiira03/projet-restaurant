<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Security\PolitiqueMotDePasse;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class MotDePasseController extends AbstractController
{
    #[Route('/changer-mot-de-passe', name: 'app_changer_mot_de_passe', methods: ['GET', 'POST'])]
    public function changer(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        TokenStorageInterface $tokens,
        PolitiqueMotDePasse $politique,
    ): Response {
        $compte = $this->getUser();
        if (!$compte instanceof Utilisateur || !$compte->doitChangerMotDePasse()) {
            return $this->redirectToRoute('app_espace');
        }

        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'premier_mot_de_passe'])
            ->add('motDePasse', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Nouveau mot de passe'],
                'second_options' => ['label' => 'Confirmer le nouveau mot de passe'],
                'options' => ['attr' => ['autocomplete' => 'new-password']],
            ])->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $erreur = $politique->erreur($form->get('motDePasse')->getData());
            if ($erreur !== null) {
                $form->addError(new FormError($erreur));
            }
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $nouveau = $form->get('motDePasse')->getData();
            $hachageTemporaire = $compte->getPassword();
            $resultat = $em->wrapInTransaction(function () use ($em, $hasher, $compte, $nouveau, $hachageTemporaire): ?bool {
                $courant = $em->find(Utilisateur::class, $compte->getId(), LockMode::PESSIMISTIC_WRITE);
                if (!$courant?->estActif() || !$courant->doitChangerMotDePasse() || $courant->getPassword() !== $hachageTemporaire) {
                    return null;
                }
                if ($hasher->isPasswordValid($courant, $nouveau)) {
                    return false;
                }

                $courant->remplacerMotDePasseTemporaire($hasher->hashPassword($courant, $nouveau));

                return true;
            });
            if ($resultat !== false) {
                $tokens->setToken(null);
                $request->getSession()->invalidate();

                return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
            }
            $form->addError(new FormError('Choisissez un mot de passe différent du mot de passe temporaire.'));
        }

        return $this->render('security/changer_mot_de_passe.html.twig', [
            'titre' => 'Choisir un mot de passe', 'form' => $form,
        ]);
    }
}
