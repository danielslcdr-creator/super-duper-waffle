<?php

namespace App\Repository;

use App\Entity\Follow;
use App\Entity\User;
use App\Entity\Wishlist;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Follow>
 */
class FollowRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Follow::class);
    }

    // La participation (active ou en souvenir) d'un utilisateur à une liste, ou null
    public function findParticipation(User $user, Wishlist $wishlist): ?Follow
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.follower = :user')
            ->andWhere('f.wishlist = :wishlist')
            ->setParameter('user', $user)
            ->setParameter('wishlist', $wishlist)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // Les id des listes qu'un utilisateur garde en souvenir (ex : [2, 5])
    public function findSouvenirWishlistIds(User $user): array
    {
        $ids = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.wishlist)')   // juste l'id de la liste, pas l'objet entier
            ->andWhere('f.follower = :user')
            ->andWhere('f.archived = true')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map('intval', $ids);
    }

//    /**
//     * @return Follow[] Returns an array of Follow objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('f')
//            ->andWhere('f.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('f.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Follow
//    {
//        return $this->createQueryBuilder('f')
//            ->andWhere('f.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
