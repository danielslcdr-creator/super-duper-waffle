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
use App\Security\Voter\WishlistVoter;
use App\Service\ParticipationManager;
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
    public function new(Request $request, EntityManagerInterface $em, ParticipationManager $participations, #[CurrentUser] User $user): Response
    {
        $wishlist = new Wishlist();
        $form = $this->createForm(WishlistType::class, $wishlist);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Ce que l'utilisateur ne choisit pas : le propriétaire et le code d'accès
            $wishlist->setOwner($user);
            $wishlist->setAccessCode($participations->genererCode());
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
        $follow = $user ? $followRepository->findParticipation($user, $wishlist) : null;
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
                // On garde le CODE en session (pas juste « true ») : s'il change, l'accès tombe
                $session->set($cle, $wishlist->getAccessCode());
                return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
            }
            $this->addFlash('error', 'Code incorrect.');
        }

        // 4. Ni propriétaire, ni participant (actif ou souvenir), ni code donné : on demande le code
        $codeValide = $session->get($cle) === $wishlist->getAccessCode();
        if (!$estProprietaire && !$aUneParticipation && !$codeValide) {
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
            'follow' => $follow,
            // Seul le propriétaire reçoit la liste des participants (noms seulement)
            'participants' => $estProprietaire ? $followRepository->findBy(['wishlist' => $wishlist]) : [],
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
        if ($request->getSession()->get('wishlist_access_' . $wishlist->getId()) !== $wishlist->getAccessCode()) {
            throw $this->createAccessDeniedException();
        }

        $follow = $followRepository->findParticipation($user, $wishlist);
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
    public function unfollow(Wishlist $wishlist, Request $request, EntityManagerInterface $em, FollowRepository $followRepository, ParticipationManager $participations, #[CurrentUser] User $user): Response
    {
        $follow = $followRepository->findParticipation($user, $wishlist);
        if (!$follow || $follow->isArchived()) {
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        // Mes achats sur cette liste
        $mesAchats = $participations->achatsDe($user, $wishlist);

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
                    $participations->quitter($follow);

                    $this->addFlash('success', 'Tu ne suis plus la wishlist de ' . $wishlist->getOwner()->getName() . '.'
                        . ($mesAchats ? ' Tes achats ont été annulés.' : ''));
                    return $this->redirectToRoute('app_my_follows');
                }
            }

            // Raison B : « Événement passé »
            if ($raison === 'passe') {
                if ($choix === 'supprimer') {
                    // Même règle que « Je ne veux plus suivre » : les achats repartent dans la liste
                    $participations->quitter($follow);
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
    public function purchase(Wish $wish, Request $request, EntityManagerInterface $em, #[CurrentUser] User $user): Response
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

        // 3. Le Voter : participant actif ET liste ouverte
        if (!$this->isGranted(WishlistVoter::PARTICIPATE, $wishlist)) {
            $this->addFlash('error', 'Tu ne peux pas réserver ce cadeau : participe à la liste (ou l\'événement est terminé).');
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

        // Le Voter : lecture seule si liste archivée OU gardée en souvenir
        if (!$this->isGranted(WishlistVoter::PARTICIPATE, $purchase->getWish()->getWishlist())) {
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
            'souvenirs' => $followRepository->findSouvenirWishlistIds($user),
        ]);
    }

    #[Route('/my/wishlists', name: 'app_my_wishlists')]
    #[IsGranted('ROLE_USER')]
    public function myWishlists(#[CurrentUser] User $user, FollowRepository $followRepository): Response
    {
        $listes = $user->getWishlists();

        // Nombre de participants par liste : [id de la liste => nombre]
        $nbParticipants = [];
        foreach ($listes as $liste) {
            $nbParticipants[$liste->getId()] = $followRepository->count(['wishlist' => $liste]);
        }

        return $this->render('wishlist/my_wishlists.html.twig', [
            'ouvertes' => $listes->filter(fn (Wishlist $w) => !$w->isArchived()),
            'archivees' => $listes->filter(fn (Wishlist $w) => $w->isArchived()),
            'nbParticipants' => $nbParticipants,
        ]);
    }

    #[Route('/my/follows', name: 'app_my_follows')]
    #[IsGranted('ROLE_USER')]
    public function myFollows(#[CurrentUser] User $user, FollowRepository $followRepository): Response
    {
        return $this->render('wishlist/my_follows.html.twig', [
            // Souvenirs dont la liste vient d'être réouverte : affichés en haut
            'remontees' => $followRepository->findBy(['follower' => $user, 'archived' => true, 'pendingReopen' => true]),
            'participations' => $followRepository->findBy(['follower' => $user, 'archived' => false]),
            'anciennes' => $followRepository->findBy(['follower' => $user, 'archived' => true, 'pendingReopen' => false]),
        ]);
    }

    #[Route('/wishlist/{id}/regenerate-code', name: 'app_wishlist_regenerate_code', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function regenerateCode(Wishlist $wishlist, Request $request, EntityManagerInterface $em, ParticipationManager $participations): Response
    {
        $this->verifierProprietaire($wishlist, $request, 'regenerate');

        // Nouveau code : ceux qui avaient seulement tapé l'ancien code perdent l'accès
        $wishlist->setAccessCode($participations->genererCode());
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
        $this->denyAccessUnlessGranted(WishlistVoter::MANAGE, $wishlist);
    }

    // ===== Étape 3 : le propriétaire retire un participant =====
    #[Route('/follow/{id}/remove', name: 'app_follow_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function removeFollower(Follow $follow, Request $request, ParticipationManager $participations): Response
    {
        $wishlist = $follow->getWishlist();

        if (!$this->isCsrfTokenValid('remove_follow' . $follow->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        // Seul le propriétaire de la liste peut retirer quelqu'un
        $this->denyAccessUnlessGranted(WishlistVoter::MANAGE, $wishlist);

        // Ses achats sont annulés : les cadeaux reviennent dans la liste
        $nom = $follow->getFollower()->getName();
        $participations->quitter($follow);

        $this->addFlash('success', $nom . ' ne participe plus à ta liste.');
        return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
    }

    // ===== Étape 5 : les souvenirs =====
    #[Route('/follow/{id}/rejoin', name: 'app_follow_rejoin', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function rejoin(Follow $follow, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierMonSouvenir($follow, $request, 'rejoin');
        $wishlist = $follow->getWishlist();

        if ($wishlist->isArchived()) {
            $this->addFlash('error', 'Impossible de reparticiper, la liste est archivée par ' . $wishlist->getOwner()->getName() . '.');
            return $this->redirectToRoute('app_my_follows');
        }

        // Pas besoin de retaper le code : il participait déjà
        $follow->setArchived(false);
        $follow->setPendingReopen(false);
        $em->flush();

        $this->addFlash('success', 'Tu participes à nouveau à la wishlist de ' . $wishlist->getOwner()->getName() . ' !');
        return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
    }

    #[Route('/follow/{id}/keep', name: 'app_follow_keep', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function keepSouvenir(Follow $follow, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierMonSouvenir($follow, $request, 'keep');

        // Elle redescend dans les souvenirs (et remontera à la prochaine réouverture)
        $follow->setPendingReopen(false);
        $em->flush();

        $this->addFlash('success', 'Liste conservée en souvenir.');
        return $this->redirectToRoute('app_my_follows');
    }

    #[Route('/follow/{id}/delete', name: 'app_follow_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function deleteSouvenir(Follow $follow, Request $request, ParticipationManager $participations): Response
    {
        $this->verifierMonSouvenir($follow, $request, 'delete_souvenir');

        // Ses achats repartent dans la liste (même si elle est archivée)
        $nbAchats = $participations->quitter($follow);

        $this->addFlash('success', 'Souvenir supprimé.' . ($nbAchats > 0 ? ' Tes achats sont repartis dans la liste.' : ''));
        return $this->redirectToRoute('app_my_follows');
    }

    // Vérifie le jeton CSRF, que c'est MA participation, et qu'elle est bien en souvenir
    private function verifierMonSouvenir(Follow $follow, Request $request, string $action): void
    {
        if (!$this->isCsrfTokenValid($action . $follow->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($follow->getFollower() !== $this->getUser() || !$follow->isArchived()) {
            throw $this->createAccessDeniedException();
        }
    }
}
