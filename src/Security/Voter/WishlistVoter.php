<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Entity\Wishlist;
use App\Repository\FollowRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

// Voter (slide 20) : toutes les règles « qui a le droit de faire quoi » sur une liste
final class WishlistVoter extends Voter
{
    public const MANAGE = 'WISHLIST_MANAGE';           // gérer sa liste (partager, archiver, supprimer, retirer un participant)
    public const EDIT = 'WISHLIST_EDIT';               // modifier les souhaits : propriétaire + liste ouverte
    public const PARTICIPATE = 'WISHLIST_PARTICIPATE'; // acheter / annuler : participant actif + liste ouverte

    public function __construct(private FollowRepository $followRepository)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::MANAGE, self::EDIT, self::PARTICIPATE], true)
            && $subject instanceof Wishlist;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;   // pas connecté
        }

        /** @var Wishlist $wishlist */
        $wishlist = $subject;
        $estProprietaire = $wishlist->getOwner() === $user;

        return match ($attribute) {
            self::MANAGE => $estProprietaire,
            self::EDIT => $estProprietaire && !$wishlist->isArchived(),
            self::PARTICIPATE => $this->peutParticiper($user, $wishlist, $estProprietaire),
            default => false,
        };
    }

    private function peutParticiper(User $user, Wishlist $wishlist, bool $estProprietaire): bool
    {
        if ($estProprietaire || $wishlist->isArchived()) {
            return false;
        }
        $follow = $this->followRepository->findParticipation($user, $wishlist);

        // Il faut une participation active (pas un souvenir)
        return $follow !== null && !$follow->isArchived();
    }
}
