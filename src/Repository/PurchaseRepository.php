<?php

namespace App\Repository;

use App\Entity\Purchase;
use App\Entity\User;
use App\Entity\Wishlist;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Purchase>
 */
class PurchaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Purchase::class);
    }

    // Les achats d'un utilisateur sur une liste (jointure Purchase -> Wish)
    public function findByBuyerAndWishlist(User $buyer, Wishlist $wishlist): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.wish', 'w')
            ->andWhere('p.buyer = :buyer')
            ->andWhere('w.wishlist = :wishlist')
            ->setParameter('buyer', $buyer)
            ->setParameter('wishlist', $wishlist)
            ->getQuery()
            ->getResult();
    }

//    /**
//     * @return Purchase[] Returns an array of Purchase objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('p.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Purchase
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
