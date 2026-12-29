<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Http;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\UserInvitation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\RouterInterface;

/**
 * The test_headless environment: crud_kit.admin disabled, the API under /api.
 */
final class HeadlessTest extends WebTestCase
{
    use TestHelpers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'test_headless']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function backOfficePages(): iterable
    {
        yield 'home' => ['GET', '/admin/'];
        yield 'login' => ['GET', '/admin/login'];
        yield 'password' => ['GET', '/admin/password/forgot'];
        yield 'list of a resource' => ['GET', '/admin/product'];
        yield 'creation of a resource' => ['POST', '/admin/product/new'];
        yield 'roles' => ['GET', '/admin/security/roles'];
        yield 'users' => ['GET', '/admin/security/users'];
        yield 'account' => ['GET', '/admin/account'];
        yield 'API at its default place' => ['GET', '/admin/api/product'];
    }

    #[DataProvider('backOfficePages')]
    public function testBackOfficeDoesNotExist(string $method, string $path): void
    {
        $this->client->request($method, $path);

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyTheApiHasRoutes(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $paths = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, 'core_')) {
                $paths[] = $route->getPath();
            }
        }

        self::assertNotEmpty($paths);
        self::assertSame([], array_values(array_filter($paths, static fn (string $path): bool => !str_starts_with($path, '/api/'))));
    }

    public function testApiAnswersUnderItsPrefixAndIsNeverStored(): void
    {
        $this->client->request('GET', '/api/product');
        self::assertResponseStatusCodeSame(401);

        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        [, $plain] = $tokens->create($this->account(['ROLE_ADMIN', 'ROLE_API']), 'test');
        $this->client->request('GET', '/api/product', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $plain]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testEmailsLinkToTheFrontEnd(): void
    {
        $invitation = self::getContainer()->get(UserInvitation::class);
        self::assertInstanceOf(UserInvitation::class, $invitation);

        $invitation->send($this->account([]));

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertMatchesRegularExpression('#https://app\.example\.com/reset\?token=[A-Za-z0-9_-]{43}\s#', (string) $email->getTextBody());
    }
}
