<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Resource;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Tests\App\Entity\Category;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

abstract class CrudTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @param list<string> $roles
     */
    protected function logIn(array $roles = ['ROLE_ADMIN']): void
    {
        $user = new User()->setEmail(bin2hex(random_bytes(4)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        $this->client->loginUser($user);
    }

    protected function product(string $name, int $price = 100, ?Category $category = null): Product
    {
        $product = new Product()->setName($name)->setPrice($price)->setCategory($category);
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();

        return $product;
    }

    protected function category(string $name): Category
    {
        $category = new Category($name);
        $this->entityManager()->persist($category);
        $this->entityManager()->flush();

        return $category;
    }

    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @return list<string> text of the cells of one list column
     */
    protected function column(int $index): array
    {
        return array_values($this->client->getCrawler()->filter('tbody tr')->each(
            static fn ($row): string => $row->filter('td')->eq($index)->text(),
        ));
    }
}
