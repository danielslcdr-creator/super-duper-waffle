<?php

namespace App\Controller;

use App\Entity\Follow;
use App\Entity\Purchase;
use App\Entity\Wish;
use App\Entity\Wishlist;
use App\Repository\FollowRepository;
use App\Repository\PurchaseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class WishlistController extends AbstractController
{
    use TargetPathTrait;

    #[Route('/wishlist/{id}', name: 'app_wishlist_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Wishlist $wishlist, Request $request): Response
    {
        $session = $request->getSession();
        $cle = 'wishlist_access_' . $wishlist->getId();

        // 1. Le visiteur vient d'envoyer un code
        if ($request->isMethod('POST')) {
            if ($request->request->get('code') === $wishlist->getAccessCode()) {
                $session->set($cle, true);
                return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
            }
            $this->addFlash('error', 'Code incorrect.');
        }

        // 2. Pas encore le bon code : on demande le code
        if (!$session->get($cle)) {
            return $this->render('wishlist/code.html.twig', [
                'wishlist' => $wishlist,
            ]);
        }

        // Visiteur non connecté : on note cette page comme page de retour
        if (!$this->getUser()) {
            $this->saveTargetPath($session, 'main', $request->getUri());
        }

        // 3. Code OK : on affiche la liste
        return $this->render('wishlist/show.html.twig', [
            'wishlist' => $wishlist,
        ]);
    }

    #[Route('/wish/{id}/purchase', name: 'app_wish_purchase', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function purchase(Wish $wish, Request $request, EntityManagerInterface $em, FollowRepository $followRepository): Response
    {
        $wishlist = $wish->getWishlist();
        $user = $this->getUser();
        $retour = $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);

        // 1. Protection CSRF : le clic vient bien de notre page
        if (!$this->isCsrfTokenValid('purchase' . $wish->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // 2. A-t-il accès à cette liste ? (code donné OU il la suit déjà)
        $follow = $followRepository->findOneBy(['follower' => $user, 'wishlist' => $wishlist]);
        if (!$request->getSession()->get('wishlist_access_' . $wishlist->getId()) && !$follow) {
            throw $this->createAccessDeniedException();
        }

        // 3. Le propriétaire ne s'achète pas ses propres cadeaux
        if ($wishlist->getOwner() === $user) {
            $this->addFlash('error', 'Tu ne peux pas acheter tes propres cadeaux.');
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

        // 6. On crée le Follow s'il n'existe pas encore
        if (!$follow) {
            $follow = new Follow();
            $follow->setFollower($user);
            $follow->setWishlist($wishlist);
            $em->persist($follow);
        }

        $em->flush();

        $this->addFlash('success', 'C\'est noté : « ' . $wish->getTitle() . ' » est pour toi !');
        return $retour;
    }

    #[Route('/purchase/{id}/cancel', name: 'app_purchase_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cancel(Purchase $purchase, Request $request, EntityManagerInterface $em): Response
    {
        // Protection CSRF
        if (!$this->isCsrfTokenValid('cancel' . $purchase->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // Seul celui qui a acheté peut annuler
        if ($purchase->getBuyer() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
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
    public function myPurchases(PurchaseRepository $purchaseRepository): Response
    {
        return $this->render('wishlist/my_purchases.html.twig', [
            'purchases' => $purchaseRepository->findBy(['buyer' => $this->getUser()], ['createdAt' => 'DESC']),
        ]);
    }
}