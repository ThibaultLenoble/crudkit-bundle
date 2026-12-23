<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Tests\App\Entity\Category;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class CrudTestCase extends WebTestCase
{
    use TestHelpers;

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
        $this->client->loginUser($this->account($roles));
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
