<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Menu;
use App\Entity\Plat;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Service\AllergenesCarte;
use App\Service\PriseCommandeSalle;
use App\Service\ServiceLigneCommande;
use App\Service\ValidationLigneCommande;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_SERVEUR')]
#[Route('/salle')]
final class SalleController extends AbstractController
{
    public function __construct(private readonly AllergenesCarte $allergenesCarte)
    {
    }

    #[Route('', name: 'app_salle', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em, ValidationLigneCommande $validation): Response
    {
        $serveur = $this->serveur();
        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'creer_commande'])
            ->add('table', IntegerType::class, [
                'label' => 'Numéro de table',
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 1, max: 2147483647)],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $commande = new Commande($form->get('table')->getData(), $serveur);
            $em->persist($commande);
            $em->flush();

            return $this->redirectToRoute('app_salle_commande', ['id' => $commande->getId()], Response::HTTP_SEE_OTHER);
        }

        $commandes = $em->getRepository(Commande::class);
        $onglet = $request->query->getString('vue');
        return $this->render('salle/index.html.twig', [
            'titre' => 'Salle',
            'form' => $form,
            'onglet' => in_array($onglet, ['brouillons', 'cours', 'historique'], true) ? $onglet : 'nouvelle',
            'catalogue' => !in_array($onglet, ['brouillons', 'cours', 'historique'], true) ? $this->catalogue($em, $validation) : [],
            'categories' => $em->getRepository(CategoriePlat::class)->findBy([], ['nom' => 'ASC']),
            'brouillons' => $commandes->findBy(['saisiePar' => $serveur, 'statut' => StatutCommande::BROUILLON], ['id' => 'DESC']),
            'commandes' => $commandes->findBy(['statut' => [StatutCommande::VALIDEE, StatutCommande::SERVIE]], ['id' => 'DESC']),
        ]);
    }

    #[Route('/commandes/{id<\d+>}', name: 'app_salle_commande', methods: ['GET', 'POST'])]
    public function commande(int $id, Request $request, EntityManagerInterface $em, PriseCommandeSalle $salle, ValidationLigneCommande $validation): Response
    {
        $serveur = $this->serveur();
        $commande = $em->find(Commande::class, $id) ?? throw $this->createNotFoundException();
        $editable = $commande->getSaisiePar()->getId() === $serveur->getId()
            && $commande->getStatut() === StatutCommande::BROUILLON;
        if (!$editable && ($request->isMethod('POST')
            || !in_array($commande->getStatut(), [StatutCommande::VALIDEE, StatutCommande::SERVIE], true))) {
            throw $this->createAccessDeniedException();
        }

        $form = null;
        $catalogue = [];
        if ($editable) {
            $catalogue = $this->catalogue($em, $validation);
            $form = $this->createFormBuilder(null, ['csrf_token_id' => 'ajouter_ligne_'.$id])
                ->add('article', ChoiceType::class, [
                    'label' => 'Plat ou menu',
                    'expanded' => true,
                    'choices' => [
                        'Plats' => array_column(array_filter($catalogue, static fn (array $fiche): bool => $fiche['article'] instanceof Plat), 'article'),
                        'Menus fixes' => array_column(array_filter($catalogue, static fn (array $fiche): bool => $fiche['article'] instanceof Menu), 'article'),
                    ],
                    'choice_attr' => static fn (Plat|Menu $article): array => [
                        'data-categorie' => $article instanceof Menu ? 'menus' : (string) $article->getCategorie()?->getId(),
                    ],
                    'choice_value' => static fn (Plat|Menu|null $article): string => $article === null
                        ? '' : ($article instanceof Plat ? 'plat-' : 'menu-').$article->getId(),
                    'choice_label' => static fn (Plat|Menu $article): string => $article->getNom().' · '
                        .($article instanceof Plat ? $article->getPrixCarte() : $article->getPrixMenu()).' DH',
                    'constraints' => [new Assert\NotNull()],
                ])
                ->getForm();
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                try {
                    $salle->ajouter($id, $serveur, $form->get('article')->getData());
                } catch (\DomainException $e) {
                    $this->addFlash('error', $e->getMessage());
                }

                return $this->retourCommande($id);
            }
        }

        return $this->render('salle/commande.html.twig', [
            'titre' => 'Table '.$commande->getNumeroTable(),
            'commande' => $commande,
            'catalogue' => $catalogue,
            'categories' => $editable ? $em->getRepository(CategoriePlat::class)->findBy([], ['nom' => 'ASC']) : [],
            'form' => $form,
        ]);
    }

    #[Route('/commandes/{id<\d+>}/lignes/{ligneId<\d+>}/retirer', name: 'app_salle_retirer', methods: ['POST'])]
    public function retirer(int $id, int $ligneId, Request $request, PriseCommandeSalle $salle): Response
    {
        $this->verifierJeton($request, 'retirer_ligne_'.$id.'_'.$ligneId);
        try {
            $salle->retirer($id, $ligneId, $this->serveur());
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->retourCommande($id);
    }

    #[Route('/commandes/{id<\d+>}/valider', name: 'app_salle_valider', methods: ['POST'])]
    public function valider(int $id, Request $request, PriseCommandeSalle $salle): Response
    {
        $this->verifierJeton($request, 'valider_commande_'.$id);
        try {
            $salle->valider($id, $this->serveur());
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (RetryableException) {
            $this->addFlash('error', 'Le stock est en cours de mise à jour. Réessayez la validation.');
        }

        return $this->retourCommande($id);
    }

    #[Route('/commandes/{id<\d+>}/lignes/{ligneId<\d+>}/servir', name: 'app_salle_servir', methods: ['POST'])]
    public function servir(int $id, int $ligneId, Request $request, EntityManagerInterface $em, ServiceLigneCommande $service): Response
    {
        $serveur = $this->serveur();
        $this->verifierJeton($request, 'servir_ligne_'.$id.'_'.$ligneId);
        $ligne = $em->find(LigneCommande::class, $ligneId);
        if ($ligne === null || $ligne->getCommande()->getId() !== $id) {
            throw $this->createNotFoundException();
        }
        // Le brouillon reste privé, même lorsque certaines de ses lignes sont réservées.
        if ($ligne->getCommande()->getStatut() === StatutCommande::BROUILLON
            && $ligne->getCommande()->getSaisiePar()->getId() !== $serveur->getId()) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->addFlash('success', $service->servir($ligneId) ? 'Ligne servie.' : 'Cette ligne est déjà servie.');
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (RetryableException) {
            $this->addFlash('error', 'Le stock est en cours de mise à jour. Réessayez le service.');
        }

        return $this->retourCommande($id);
    }

    private function catalogue(EntityManagerInterface $em, ValidationLigneCommande $validation): array
    {
        $fiches = $cacheStock = [];
        foreach ([
            'plat' => $em->getRepository(Plat::class)->findBy([], ['nom' => 'ASC']),
            'menu' => $em->getRepository(Menu::class)->findBy([], ['nom' => 'ASC']),
        ] as $type => $articles) {
            foreach ($articles as $article) {
                $fiches[$type.'-'.$article->getId()] = [
                    'article' => $article,
                    'menu' => $article instanceof Menu,
                    'nom' => $article->getNom(),
                    'categorie' => $article instanceof Plat ? $article->getCategorie() : null,
                    'prix' => $article instanceof Plat ? $article->getPrixCarte() : $article->getPrixMenu(),
                    'allergenes' => $article instanceof Plat ? $this->allergenesCarte->pourPlat($article) : $this->allergenesCarte->pourMenu($article),
                ] + $validation->apercu($article, $cacheStock);
            }
        }

        return $fiches;
    }

    private function serveur(): Utilisateur
    {
        $compte = $this->getUser();
        if (!$compte instanceof Utilisateur || !$compte->estActif()) {
            throw $this->createAccessDeniedException();
        }

        return $compte;
    }

    private function verifierJeton(Request $request, string $jeton): void
    {
        if (!$this->isCsrfTokenValid($jeton, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function retourCommande(int $id): Response
    {
        return $this->redirectToRoute('app_salle_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
