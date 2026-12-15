<?php

namespace App\Controller;

use App\Entity\Follow;
use App\Entity\Purchase;
use App\Entity\Wish;
use App\Entity\User;
use App\Entity\Wishlist;
use App\Form\WishlistType;
use App\Repository\FollowRepository;
use App\Repository\PurchaseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class WishlistController extends AbstractController
{
    use TargetPathTrait;

    #[Route('/wishlist/new', name: 'app_wishlist_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request, EntityManagerInterface $em, #[CurrentUser] User $user): Response
    {
        $wishlist = new Wishlist();
        $form = $this->createForm(WishlistType::class, $wishlist);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Ce que l'utilisateur ne choisit pas : le propriétaire et le code d'accès
            $wishlist->setOwner($user);
            $wishlist->setAccessCode($this->genererCode());
            $em->persist($wishlist);
            $em->flush();

            $this->addFlash('success', 'Ta liste « ' . $wishlist->getName() . ' » est créée. Ajoute tes premiers souhaits !');
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        return $this->render('wishlist/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/wishlist/{id}', name: 'app_wishlist_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Wishlist $wishlist, Request $request, FollowRepository $followRepository): Response
    {
        $session = $request->getSession();
        $cle = 'wishlist_access_' . $wishlist->getId();

        // 1. Qui regarde ? (propriétaire / participant actif ou en souvenir / autre)
        $user = $this->getUser();
        $estProprietaire = $user && $wishlist->getOwner() === $user;
        $follow = $user ? $followRepository->findOneBy(['follower' => $user, 'wishlist' => $wishlist]) : null;
        $aUneParticipation = $follow !== null;

        // 2. Liste archivée et jamais participé : événement terminé (ni code, ni liste)
        if ($wishlist->isArchived() && !$estProprietaire && !$aUneParticipation) {
            return $this->render('wishlist/ended.html.twig', [
                'wishlist' => $wishlist,
            ]);
        }

        // 3. Le visiteur vient d'envoyer un code
        if ($request->isMethod('POST')) {
            if ($request->request->get('code') === $wishlist->getAccessCode()) {
                $session->set($cle, true);
                return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
            }
            $this->addFlash('error', 'Code incorrect.');
        }

        // 4. Ni propriétaire, ni participant (actif ou souvenir), ni code donné : on demande le code
        if (!$estProprietaire && !$aUneParticipation && !$session->get($cle)) {
            return $this->render('wishlist/code.html.twig', [
                'wishlist' => $wishlist,
            ]);
        }

        // Visiteur non connecté : on note cette page comme page de retour
        if (!$user) {
            $this->saveTargetPath($session, 'main', $request->getUri());
        }

        // 5. Lecture seule : liste archivée par le propriétaire OU gardée en souvenir
        $estSouvenir = $follow && $follow->isArchived();
        $lectureSeule = $wishlist->isArchived() || $estSouvenir;

        // 6. On affiche la liste (le template choisit la vue)
        return $this->render('wishlist/show.html.twig', [
            'wishlist' => $wishlist,
            'estProprietaire' => $estProprietaire,
            'aUneParticipation' => $aUneParticipation,
            'estSouvenir' => $estSouvenir,
            'lectureSeule' => $lectureSeule,
        ]);
    }

    #[Route('/wishlist/{id}/follow', name: 'app_wishlist_follow', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function follow(Wishlist $wishlist, Request $request, EntityManagerInterface $em, FollowRepository $followRepository, #[CurrentUser] User $user): Response
    {
        $retour = $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);

        if (!$this->isCsrfTokenValid('follow' . $wishlist->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // Le propriétaire ne participe pas à sa propre liste
        if ($wishlist->getOwner() === $user) {
            return $retour;
        }

        // Liste archivée : plus de nouvelle participation
        if ($wishlist->isArchived()) {
            $this->addFlash('error', 'Cet événement est terminé.');
            return $retour;
        }

        // Il faut avoir donné le bon code pour pouvoir participer
        if (!$request->getSession()->get('wishlist_access_' . $wishlist->getId())) {
            throw $this->createAccessDeniedException();
        }

        $follow = $followRepository->findOneBy(['follower' => $user, 'wishlist' => $wishlist]);
        if ($follow) {
            // Ancienne participation gardée en souvenir : on la réactive
            $follow->setArchived(false);
            $follow->setPendingReopen(false);
        } else {
            $follow = new Follow();
            $follow->setFollower($user);
            $follow->setWishlist($wishlist);
            $em->persist($follow);
        }
        $em->flush();

        $this->addFlash('success', 'Tu participes maintenant à la wishlist de ' . $wishlist->getOwner()->getName() . ' !');
        return $retour;
    }

    #[Route('/wishlist/{id}/unfollow', name: 'app_wishlist_unfollow', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function unfollow(Wishlist $wishlist, Request $request, EntityManagerInterface $em, FollowRepository $followRepository, #[CurrentUser] User $user): Response
    {
        $follow = $followRepository->findOneBy(['follower' => $user, 'wishlist' => $wishlist]);
        if (!$follow || $follow->isArchived()) {
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        // Mes achats sur cette liste
        $mesAchats = [];
        foreach ($wishlist->getWishes() as $wish) {
            if ($wish->getPurchase() && $wish->getPurchase()->getBuyer() === $user) {
                $mesAchats[] = $wish->getPurchase();
            }
        }

        // Étape 1 (GET) : pourquoi ne plus suivre ?
        // Liste archivée : l'événement est forcément passé, on saute la question
        $etape = $wishlist->isArchived() ? 'choix_passe' : 'raison';

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('unfollow' . $wishlist->getId(), $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $raison = $request->request->get('raison');
            $choix = $request->request->get('choix');

            // Raison A : « Je ne veux plus suivre cette liste »
            if ($raison === 'stop') {
                if ($mesAchats && $choix !== 'confirmer') {
                    $etape = 'confirmer_stop';   // dernier avertissement : les achats seront annulés
                } else {
                    foreach ($mesAchats as $achat) {
                        $em->remove($achat);
                    }
                    $em->remove($follow);
                    $em->flush();

                    $this->addFlash('success', 'Tu ne suis plus la wishlist de ' . $wishlist->getOwner()->getName() . '.'
                        . ($mesAchats ? ' Tes achats ont été annulés.' : ''));
                    return $this->redirectToRoute('app_my_follows');
                }
            }

            // Raison B : « Événement passé »
            if ($raison === 'passe') {
                if ($choix === 'supprimer') {
                    // Même règle que « Je ne veux plus suivre » : les achats repartent dans la liste
                    foreach ($mesAchats as $achat) {
                        $em->remove($achat);
                    }
                    $em->remove($follow);
                    $em->flush();
                    $this->addFlash('success', 'Participation supprimée.'
                        . ($mesAchats ? ' Tes achats sont repartis dans la liste.' : ''));
                    return $this->redirectToRoute('app_my_follows');
                }
                if ($choix === 'souvenir') {
                    $follow->setArchived(true);
                    $em->flush();
                    $this->addFlash('success', 'Participation gardée en souvenir.');
                    return $this->redirectToRoute('app_my_follows');
                }
                $etape = 'choix_passe';   // supprimer ou garder en souvenir ?
            }
        }

        return $this->render('wishlist/unfollow.html.twig', [
            'wishlist' => $wishlist,
            'etape' => $etape,
            'mesAchats' => $mesAchats,
        ]);
    }

    #[Route('/wish/{id}/purchase', name: 'app_wish_purchase', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function purchase(Wish $wish, Request $request, EntityManagerInterface $em, FollowRepository $followRepository, #[CurrentUser] User $user): Response
    {
        $wishlist = $wish->getWishlist();
        $retour = $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);

        // 1. Protection CSRF : le clic vient bien de notre page
        if (!$this->isCsrfTokenValid('purchase' . $wish->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // 2. Le propriétaire ne s'achète pas ses propres cadeaux
        if ($wishlist->getOwner() === $user) {
            $this->addFlash('error', 'Tu ne peux pas acheter tes propres cadeaux.');
            return $retour;
        }

        // 3. Il faut participer à la liste pour acheter
        $follow = $followRepository->findOneBy(['follower' => $user, 'wishlist' => $wishlist]);
        if (!$follow || $follow->isArchived()) {
            $this->addFlash('error', 'Participe d\'abord à la wishlist pour réserver un cadeau.');
            return $retour;
        }

        // Lecture seule : liste archivée par le propriétaire OU gardée en souvenir
        if ($wishlist->isArchived() || $follow->isArchived()) {
            $this->addFlash('error', 'Événement terminé, plus d\'achat possible.');
            return $retour;
        }

        // 4. Déjà acheté par quelqu'un d'autre ?
        if ($wish->getPurchase() !== null) {
            $this->addFlash('error', 'Ce cadeau a déjà été pris.');
            return $retour;
        }

        // 5. On enregistre l'achat
        $purchase = new Purchase();
        $purchase->setBuyer($user);
        $purchase->setWish($wish);
        $purchase->setCreatedAt(new \DateTimeImmutable());
        $em->persist($purchase);
        $em->flush();

        $this->addFlash('success', 'C\'est noté : « ' . $wish->getTitle() . ' » est pour toi !');
        return $retour;
    }

    #[Route('/purchase/{id}/cancel', name: 'app_purchase_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cancel(Purchase $purchase, Request $request, EntityManagerInterface $em, FollowRepository $followRepository): Response
    {
        // Protection CSRF
        if (!$this->isCsrfTokenValid('cancel' . $purchase->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // Seul celui qui a acheté peut annuler
        if ($purchase->getBuyer() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        // Lecture seule : liste archivée par le propriétaire OU gardée en souvenir
        $wishlist = $purchase->getWish()->getWishlist();
        $follow = $followRepository->findOneBy(['follower' => $purchase->getBuyer(), 'wishlist' => $wishlist]);
        if ($wishlist->isArchived() || ($follow && $follow->isArchived())) {
            $this->addFlash('error', 'Impossible d\'annuler : la liste est en lecture seule.');
            return $this->redirect($request->headers->get('referer') ?? $this->generateUrl('app_my_purchases'));
        }

        $titre = $purchase->getWish()->getTitle();
        $em->remove($purchase);
        $em->flush();

        $this->addFlash('success', 'Achat de « ' . $titre . ' » annulé.');

        // On revient sur la page d'où vient le clic (la liste ou « Mes achats »)
        return $this->redirect($request->headers->get('referer') ?? $this->generateUrl('app_my_purchases'));
    }

    #[Route('/my/purchases', name: 'app_my_purchases')]
    #[IsGranted('ROLE_USER')]
    public function myPurchases(#[CurrentUser] User $user, PurchaseRepository $purchaseRepository, FollowRepository $followRepository): Response
    {
        return $this->render('wishlist/my_purchases.html.twig', [
            'purchases' => $purchaseRepository->findBy(['buyer' => $user], ['createdAt' => 'DESC']),
            // Id des listes que je garde en souvenir (pour cacher « Annuler »)
            'souvenirs' => array_map(
                fn (Follow $f) => $f->getWishlist()->getId(),
                $followRepository->findBy(['follower' => $user, 'archived' => true])
            ),
        ]);
    }

    #[Route('/my/wishlists', name: 'app_my_wishlists')]
    #[IsGranted('ROLE_USER')]
    public function myWishlists(#[CurrentUser] User $user): Response
    {
        $listes = $user->getWishlists();

        return $this->render('wishlist/my_wishlists.html.twig', [
            'ouvertes' => $listes->filter(fn (Wishlist $w) => !$w->isArchived()),
            'archivees' => $listes->filter(fn (Wishlist $w) => $w->isArchived()),
        ]);
    }

    #[Route('/my/follows', name: 'app_my_follows')]
    #[IsGranted('ROLE_USER')]
    public function myFollows(#[CurrentUser] User $user, FollowRepository $followRepository): Response
    {
        return $this->render('wishlist/my_follows.html.twig', [
            'participations' => $followRepository->findBy(['follower' => $user, 'archived' => false]),
            'anciennes' => $followRepository->findBy(['follower' => $user, 'archived' => true]),
        ]);
    }

    #[Route('/wishlist/{id}/regenerate-code', name: 'app_wishlist_regenerate_code', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function regenerateCode(Wishlist $wishlist, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('regenerate' . $wishlist->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // Seul le propriétaire peut changer le code
        if ($wishlist->getOwner() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        // Nouveau code aléatoire à 4 chiffres (ex : 0427)
        $wishlist->setAccessCode($this->genererCode());
        $em->flush();

        $this->addFlash('success', 'Nouveau code généré. Pense à renvoyer le message.');
        return $this->redirectToRoute('app_my_wishlists');
    }

    #[Route('/wishlist/{id}/archive', name: 'app_wishlist_archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function archive(Wishlist $wishlist, Request $request, EntityManagerInterface $em, FollowRepository $followRepository): Response
    {
        $this->verifierProprietaire($wishlist, $request, 'archive');

        $wishlist->setArchived(true);

        // Les souvenirs qui étaient « remontés » redescendent
        foreach ($followRepository->findBy(['wishlist' => $wishlist, 'archived' => true]) as $follow) {
            $follow->setPendingReopen(false);
        }
        $em->flush();

        $this->addFlash('success', '« ' . $wishlist->getName() . ' » est archivée.');
        return $this->redirectToRoute('app_my_wishlists');
    }

    #[Route('/wishlist/{id}/reopen', name: 'app_wishlist_reopen', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reopen(Wishlist $wishlist, Request $request, EntityManagerInterface $em, FollowRepository $followRepository): Response
    {
        $this->verifierProprietaire($wishlist, $request, 'reopen');

        $wishlist->setArchived(false);

        // Ceux qui la gardaient en souvenir : elle remonte chez eux
        foreach ($followRepository->findBy(['wishlist' => $wishlist, 'archived' => true]) as $follow) {
            $follow->setPendingReopen(true);
        }
        $em->flush();

        $this->addFlash('success', '« ' . $wishlist->getName() . ' » est réouverte.');
        return $this->redirectToRoute('app_my_wishlists');
    }

    #[Route('/wishlist/{id}/delete', name: 'app_wishlist_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function delete(Wishlist $wishlist, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierProprietaire($wishlist, $request, 'delete');

        $nom = $wishlist->getName();
        // Doctrine supprime les cadeaux (orphanRemoval) et leurs achats (cascade),
        // MySQL supprime les participations (ON DELETE CASCADE)
        $em->remove($wishlist);
        $em->flush();

        $this->addFlash('success', '« ' . $nom . ' » a été supprimée définitivement.');
        return $this->redirectToRoute('app_my_wishlists');
    }

    // Vérifie le jeton CSRF et que l'utilisateur est bien le propriétaire
    private function verifierProprietaire(Wishlist $wishlist, Request $request, string $action): void
    {
        if (!$this->isCsrfTokenValid($action . $wishlist->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($wishlist->getOwner() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    // Code d'accès aléatoire à 4 chiffres (ex : 0427)
    private function genererCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
