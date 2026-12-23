<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Http;

use CrudKit\Bundle\Tests\Functional\TestHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PrivateResponseTest extends WebTestCase
{
    use TestHelpers;

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function anonymousPaths(): iterable
    {
        yield 'login page' => ['/admin/login', true];
        yield 'redirect to the login' => ['/admin/product', true];
        yield 'unknown page of the back-office' => ['/admin/nowhere', true];
        yield 'outside the back-office' => ['/elsewhere', false];
        // Same start, other path: not the back-office
        yield 'prefix as part of a word' => ['/administration', false];
    }

    #[DataProvider('anonymousPaths')]
    public function testBackOfficeResponsesAreNeverStored(string $path, bool $private): void
    {
        $client = self::createClient();
        $client->request('GET', $path);

        $cacheControl = (string) $client->getResponse()->headers->get('Cache-Control');
        self::assertSame($private, str_contains($cacheControl, 'no-store'), $path . ': ' . $cacheControl);
    }

    public function testPagesOfASignedInUserAreNeverStored(): void
    {
        $client = self::createClient();
        $client->loginUser($this->account(['ROLE_ADMIN']));

        foreach (['/admin/', '/admin/product', '/admin/account'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            $cacheControl = (string) $client->getResponse()->headers->get('Cache-Control');
            self::assertStringContainsString('no-store', $cacheControl, $path);
            self::assertStringContainsString('private', $cacheControl, $path);
        }
    }
}
