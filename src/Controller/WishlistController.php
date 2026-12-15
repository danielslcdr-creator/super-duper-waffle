<?php

namespace App\Controller;

use App\Entity\Wishlist;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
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
}
