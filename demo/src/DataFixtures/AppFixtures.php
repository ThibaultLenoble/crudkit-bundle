<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Customer;
use App\Entity\Product;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Sample data of the demo: enough rows to try sorting, search and pagination.
 * Load with "make demo-fixtures" (appends, accounts are kept).
 */
final class AppFixtures extends Fixture
{
    private const array CATEGORIES = ['Lighting', 'Furniture', 'Kitchen', 'Office', 'Garden', 'Textiles'];
    private const array ADJECTIVES = ['Oak', 'Linen', 'Brass', 'Walnut', 'Ceramic', 'Steel', 'Wool', 'Rattan', 'Marble', 'Glass'];
    private const array NOUNS = ['lamp', 'chair', 'table', 'shelf', 'vase', 'stool', 'rug', 'mirror', 'bench', 'clock', 'basket', 'cushion'];
    private const array FIRST_NAMES = ['Alice', 'Bruno', 'Chloé', 'David', 'Emma', 'Farid', 'Gaëlle', 'Hugo', 'Inès', 'Jules', 'Karim', 'Léa', 'Marc', 'Nina', 'Oscar'];
    private const array LAST_NAMES = ['Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Petit', 'Durand', 'Leroy', 'Moreau', 'Simon', 'Laurent', 'Michel'];

    public function load(ObjectManager $manager): void
    {
        $categories = [];
        foreach (self::CATEGORIES as $name) {
            $categories[] = $category = new Category()->setName($name)->setDescription($name . ' for every room.');
            $manager->persist($category);
        }

        foreach (self::ADJECTIVES as $i => $adjective) {
            foreach (self::NOUNS as $j => $noun) {
                $manager->persist(new Product()
                    ->setName($adjective . ' ' . $noun)
                    ->setPrice(number_format(random_int(900, 89900) / 100, 2, '.', ''))
                    ->setStock(random_int(0, 250))
                    ->setActive(0 !== ($i + $j) % 7)
                    ->setCategory($categories[($i + $j) % \count($categories)]));
            }
        }

        foreach (self::FIRST_NAMES as $first) {
            foreach (array_slice(self::LAST_NAMES, 0, 4) as $last) {
                $manager->persist(new Customer()
                    ->setFirstName($first)
                    ->setLastName($last)
                    ->setEmail(strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $first) . '.' . $last . '.' . bin2hex(random_bytes(2))) . '@demo.test')
                    ->setBirthDate(new \DateTimeImmutable(\sprintf('%d-%02d-%02d', random_int(1950, 2005), random_int(1, 12), random_int(1, 28))))
                    ->setNewsletter(1 === random_int(0, 1)));
            }
        }

        $manager->flush();
    }
}
