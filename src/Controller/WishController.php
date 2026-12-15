<?php

namespace App\Controller;

use App\Entity\Wish;
use App\Entity\Wishlist;
use App\Form\WishType;
use App\Security\Voter\WishlistVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// Gestion des souhaits par le propriétaire de la liste (ajouter, modifier, supprimer)
class WishController extends AbstractController
{
    #[Route('/wishlist/{id}/wish/new', name: 'app_wish_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Wishlist $wishlist, Request $request, EntityManagerInterface $em): Response
    {
        if ($refus = $this->verifierListeModifiable($wishlist)) {
            return $refus;
        }

        $wish = new Wish();
        $wish->setWishlist($wishlist);

        $form = $this->createForm(WishType::class, $wish);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($wish);
            $em->flush();

            $this->addFlash('success', '« ' . $wish->getTitle() . ' » a été ajouté à ta liste.');
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        return $this->render('wish/form.html.twig', [
            'form' => $form,
            'wishlist' => $wishlist,
            'titrePage' => 'Ajouter un souhait',
        ]);
    }

    #[Route('/wish/{id}/edit', name: 'app_wish_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Wish $wish, Request $request, EntityManagerInterface $em): Response
    {
        $wishlist = $wish->getWishlist();
        if ($refus = $this->verifierListeModifiable($wishlist)) {
            return $refus;
        }

        // Le formulaire est pré-rempli avec le souhait existant
        $form = $this->createForm(WishType::class, $wish);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();   // l'objet existe déjà : pas besoin de persist()

            $this->addFlash('success', '« ' . $wish->getTitle() . ' » a été modifié.');
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        return $this->render('wish/form.html.twig', [
            'form' => $form,
            'wishlist' => $wishlist,
            'titrePage' => 'Modifier un souhait',
        ]);
    }

    #[Route('/wish/{id}/delete', name: 'app_wish_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function delete(Wish $wish, Request $request, EntityManagerInterface $em): Response
    {
        $wishlist = $wish->getWishlist();

        if (!$this->isCsrfTokenValid('delete_wish' . $wish->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($refus = $this->verifierListeModifiable($wishlist)) {
            return $refus;
        }

        $titre = $wish->getTitle();
        // Si quelqu'un l'avait réservé, son achat est supprimé aussi (cascade de Wish vers Purchase)
        $em->remove($wish);
        $em->flush();

        $this->addFlash('success', '« ' . $titre . ' » a été supprimé de ta liste.');
        return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
    }

    // Seul le propriétaire modifie sa liste, et seulement si elle est ouverte.
    // Renvoie une redirection si c'est refusé, sinon null.
    private function verifierListeModifiable(Wishlist $wishlist): ?Response
    {
        // Le Voter : seul le propriétaire gère sa liste
        $this->denyAccessUnlessGranted(WishlistVoter::MANAGE, $wishlist);

        // Le Voter : liste archivée = plus de modification (message clair plutôt qu'une erreur)
        if (!$this->isGranted(WishlistVoter::EDIT, $wishlist)) {
            $this->addFlash('error', 'Cette liste est archivée : réouvre-la pour la modifier.');
            return $this->redirectToRoute('app_wishlist_show', ['id' => $wishlist->getId()]);
        }

        return null;
    }
}
