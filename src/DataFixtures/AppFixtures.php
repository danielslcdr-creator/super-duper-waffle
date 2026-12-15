<?php

namespace App\DataFixtures;

use App\Entity\Follow;
use App\Entity\Purchase;
use App\Entity\User;
use App\Entity\Wish;
use App\Entity\Wishlist;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // 1. Deux utilisateurs
        $daniel = new User();
        $daniel->setEmail('daniel@test.ch');
        $daniel->setName('Daniel');
        $daniel->setPassword($this->hasher->hashPassword($daniel, 'test1234'));
        $manager->persist($daniel);

        $marie = new User();
        $marie->setEmail('marie@test.ch');
        $marie->setName('Marie');
        $marie->setPassword($this->hasher->hashPassword($marie, 'test1234'));
        $manager->persist($marie);

        // 2. Une liste pour Daniel
        $liste = new Wishlist();
        $liste->setName('Noël 2026');
        $liste->setOwner($daniel);
        $liste->setAccessCode('1234');
        $manager->persist($liste);

        // 3. Deux souhaits dans cette liste
        $puzzle = new Wish();
        $puzzle->setTitle('Puzzle 1000 pièces');
        $puzzle->setDescription('Style paysage de montagne');
        $puzzle->setWishlist($liste);
        $manager->persist($puzzle);

        $livre = new Wish();
        $livre->setTitle('L\'Étranger - Camus');
        $livre->setDescription('Édition poche Folio');
        $livre->setWishlist($liste);
        $manager->persist($livre);

        // 4. Marie suit la liste de Daniel
        $follow = new Follow();
        $follow->setFollower($marie);
        $follow->setWishlist($liste);
        $manager->persist($follow);

        // 5. Marie achète le puzzle
        $achat = new Purchase();
        $achat->setBuyer($marie);
        $achat->setWish($puzzle);
        $achat->setCreatedAt(new \DateTimeImmutable());
        $manager->persist($achat);

        // 6. Une liste pour Marie (Daniel ne la suit pas encore : à tester !)
        $listeMarie = new Wishlist();
        $listeMarie->setName('Anniversaire Marie');
        $listeMarie->setOwner($marie);
        $listeMarie->setAccessCode('5678');
        $manager->persist($listeMarie);

        $souhaitsMarie = [
            ['Carnet de voyage en cuir', 'Format A5, couleur cognac'],
            ['Cours de poterie', 'Un atelier découverte à Genève'],
            ['Plaid en laine', 'Gris clair, grande taille'],
        ];
        foreach ($souhaitsMarie as [$titre, $description]) {
            $souhait = new Wish();
            $souhait->setTitle($titre);
            $souhait->setDescription($description);
            $souhait->setWishlist($listeMarie);
            $manager->persist($souhait);
        }

        // 7. On enregistre tout en base
        $manager->flush();
    }
}