<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\UserManager;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\NativeClock;

/**
 * Calls of a front end to the API without the back-office (test_headless environment). Every
 * test has its own client IP: the rate limits outlive a test.
 */
abstract class HeadlessApiTestCase extends WebTestCase
{
    use TestHelpers;

    protected const string PASSWORD = 'correct horse battery staple 42';
    protected const string NEW_PASSWORD = 'another long passphrase 2027!';

    protected KernelBrowser $client;
    private string $ip;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'test_headless']);
        $this->client->disableReboot();
        // Rolled back with the database, but not in the cache
        $model = self::getContainer()->get(SecurityModel::class);
        self::assertInstanceOf(SecurityModel::class, $model);
        $model->invalidate();
        $this->ip = \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254));
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    protected function call(string $method, string $url, ?array $body = null, ?string $token = null): array
    {
        $server = ['REMOTE_ADDR' => $this->ip, 'CONTENT_TYPE' => 'application/json', 'HTTP_USER_AGENT' => 'Tests'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $this->client->request($method, '/api' . $url, server: $server, content: null === $body ? '' : json_encode((object) $body, \JSON_THROW_ON_ERROR));
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param list<string> $roles
     */
    protected function user(array $roles = [], ?string $email = null): AbstractUser
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager->create($email ?? bin2hex(random_bytes(6)) . '@example.com', self::PASSWORD, $roles);
    }

    protected function logIn(AbstractUser $user, string $password = self::PASSWORD): string
    {
        $data = $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => $password]);
        self::assertResponseIsSuccessful();
        self::assertIsString($data['token'] ?? null);

        return $data['token'];
    }

    protected static function code(string $secret): string
    {
        self::assertNotSame('', $secret);

        return TOTP::createFromSecret($secret, new NativeClock())->now();
    }
}
