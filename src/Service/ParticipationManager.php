<?php

namespace App\Service;

use App\Entity\Follow;
use App\Entity\User;
use App\Entity\Wishlist;
use App\Repository\PurchaseRepository;
use Doctrine\ORM\EntityManagerInterface;

// Service (slide 18) : la logique « participation » utilisée à plusieurs endroits.
// Symfony l'injecte automatiquement dans les contrôleurs (autowiring).
class ParticipationManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private PurchaseRepository $purchaseRepository,
    ) {
    }

    // Les achats d'un utilisateur sur une liste
    public function achatsDe(User $user, Wishlist $wishlist): array
    {
        return $this->purchaseRepository->findByBuyerAndWishlist($user, $wishlist);
    }

    // Supprime une participation et remet ses achats dans la liste.
    // Renvoie le nombre d'achats annulés.
    public function quitter(Follow $follow): int
    {
        $achats = $this->achatsDe($follow->getFollower(), $follow->getWishlist());
        foreach ($achats as $achat) {
            $this->em->remove($achat);
        }
        $this->em->remove($follow);
        $this->em->flush();

        return count($achats);
    }

    // Code d'accès aléatoire à 4 chiffres (ex : 0427)
    public function genererCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
