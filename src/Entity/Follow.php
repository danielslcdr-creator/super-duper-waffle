<?php

namespace App\Entity;

use App\Repository\FollowRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FollowRepository::class)]
class Follow
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $follower = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Wishlist $wishlist = null;

    // true = « ancienne participation » gardée en souvenir (événement passé)
    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    // true = la liste était en souvenir, et le propriétaire vient de la réouvrir :
    // on affiche « Reparticiper / Conserver en souvenir » en haut
    #[ORM\Column(options: ['default' => false])]
    private bool $pendingReopen = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFollower(): ?User
    {
        return $this->follower;
    }

    public function setFollower(?User $follower): static
    {
        $this->follower = $follower;

        return $this;
    }

    public function getWishlist(): ?Wishlist
    {
        return $this->wishlist;
    }

    public function setWishlist(?Wishlist $wishlist): static
    {
        $this->wishlist = $wishlist;

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): static
    {
        $this->archived = $archived;

        return $this;
    }

    public function isPendingReopen(): bool
    {
        return $this->pendingReopen;
    }

    public function setPendingReopen(bool $pendingReopen): static
    {
        $this->pendingReopen = $pendingReopen;

        return $this;
    }
}
