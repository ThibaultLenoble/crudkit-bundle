<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\UserLookup;
use CrudKit\Bundle\User\UserManager;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * crud_kit.encryption: what the database, the activity log and the sessions hold.
 */
final class EncryptionTest extends WebTestCase
{
    use TestHelpers;

    private const string PASSWORD = 'correct horse battery staple 42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'test_encryption']);
        $this->client->disableReboot();
        // The encrypted columns, for this test only: PostgreSQL rolls the tables back too
        $schema = new SchemaTool($this->entityManager());
        $metadata = $this->entityManager()->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);
        $model = self::getContainer()->get(SecurityModel::class);
        self::assertInstanceOf(SecurityModel::class, $model);
        $model->invalidate();
    }

    public function testDatabaseHoldsNothingReadable(): void
    {
        $user = $this->account(['ROLE_ADMIN'], 'ada@example.com')->setFirstName('Adelaide');
        $user->enableTotp('JBSWY3DPEHPK3PXP', []);
        $this->entityManager()->flush();

        $dump = $this->dump('app_user') . $this->dump('core_audit_log');
        foreach (['ada@example.com', 'Adelaide', 'JBSWY3DPEHPK3PXP'] as $secret) {
            self::assertStringNotContainsString($secret, $dump);
        }
        // Nor a hash anyone could compute from a list of addresses
        self::assertStringNotContainsString(hash('sha256', 'ada@example.com'), $dump);

        $this->entityManager()->clear();
        $found = $this->lookup()->byEmail(' ADA@example.com ');
        self::assertInstanceOf(User::class, $found);
        self::assertSame(['ada@example.com', 'Adelaide', 'JBSWY3DPEHPK3PXP'], [$found->getEmail(), $found->getFirstName(), $found->getTotpAuthenticationConfiguration()?->getSecret()]);
    }

    public function testAddressStaysUniqueAndCanChange(): void
    {
        $user = $this->account([], 'ada@example.com');
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);
        $user->setEmail('lovelace@example.com');
        $this->entityManager()->flush();
        self::assertNull($this->lookup()->byEmail('ada@example.com'));
        self::assertSame($user, $this->lookup()->byEmail('lovelace@example.com'));

        $this->expectException(InvalidUserException::class);
        $manager->create('Lovelace@example.com', self::PASSWORD);
    }

    public function testLoginLeavesNoAddressBehind(): void
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);
        $user = $manager->create('ada@example.com', self::PASSWORD, ['ROLE_ADMIN']);
        self::assertInstanceOf(User::class, $user);
        $user->setFirstName('Adelaide');
        $this->entityManager()->flush();

        $this->logIn('nobody@example.com', 'wrong');
        $this->logIn('ada@example.com', 'wrong');
        $this->logIn('ada@example.com', self::PASSWORD);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.c-user__email', 'ada@example.com');

        $session = serialize($this->client->getRequest()->getSession()->all());
        self::assertStringContainsString($user->getId()->toRfc4122(), $session);
        self::assertStringNotContainsString('ada@example.com', $session);
        self::assertStringNotContainsString('Adelaide', $session);

        $id = $user->getId()->toRfc4122();
        self::assertSame(
            [['login_failure', null, null], ['login_failure', $id, null], ['login', $id, null]],
            array_map(array_values(...), $this->entityManager()->getConnection()->fetchAllAssociative("SELECT action, actor, ip FROM core_audit_log WHERE action LIKE 'login%' ORDER BY id")),
        );
    }

    public function testListOfUsersFindsAWholeAddressOnly(): void
    {
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN'], 'root@example.com'));
        $this->account([], 'ada@example.com');

        $this->client->request('GET', '/admin/security/users?sort=email&q=ADA@example.com');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorTextContains('tbody tr', 'ada@example.com');
        self::assertInputValueSame('q', 'ADA@example.com');

        $this->client->request('GET', '/admin/security/users?q=ada');
        self::assertSelectorTextNotContains('tbody', 'ada@example.com');
    }

    public function testExistingRowsAreEncryptedOnce(): void
    {
        $id = $this->account(['ROLE_ADMIN'], 'old@example.com')->getId()->toRfc4122();
        $connection = $this->entityManager()->getConnection();
        // As a migration leaves them
        $connection->executeStatement("UPDATE app_user SET email = convert_to('old@example.com', 'UTF8'), first_name = convert_to('Adelaide', 'UTF8'), email_index = NULL");
        $connection->executeStatement("UPDATE core_audit_log SET actor = 'old@example.com', ip = '192.0.2.1', entity_label = 'old@example.com', changes = '{\"email\":{\"new\":\"old@example.com\"}}'");
        $this->entityManager()->clear();

        self::assertSame(Command::SUCCESS, $this->command('core:encryption:encrypt-existing')->getStatusCode());
        $encrypted = $this->dump('app_user');
        self::assertStringNotContainsString('old@example.com', $encrypted);
        self::assertStringNotContainsString('Adelaide', $encrypted);
        $user = $this->lookup()->byEmail('old@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertSame('Adelaide', $user->getFirstName());
        $this->command('core:encryption:encrypt-existing');
        self::assertSame($encrypted, $this->dump('app_user'));

        self::assertSame(Command::INVALID, $this->command('core:audit:anonymize', interactive: false)->getStatusCode());
        self::assertStringContainsString('old@example.com', $this->dump('core_audit_log'));
        self::assertSame(Command::SUCCESS, $this->command('core:audit:anonymize', ['--force' => true])->getStatusCode());
        $log = $this->dump('core_audit_log');
        self::assertStringNotContainsString('old@example.com', $log);
        self::assertStringNotContainsString('192.0.2.1', $log);
        self::assertSame($id, $connection->fetchOne('SELECT DISTINCT actor FROM core_audit_log'));
    }

    private function logIn(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/admin/login');
        $this->client->submit($crawler->filter('form:has([name=_password])')->form(['_username' => $email, '_password' => $password]));
    }

    /**
     * Raw content of a table, bytes included.
     */
    private function dump(string $table): string
    {
        $dump = '';
        foreach ($this->entityManager()->getConnection()->fetchAllNumeric('SELECT * FROM ' . $table . ' ORDER BY 1') as $row) {
            foreach ($row as $value) {
                $dump .= (\is_resource($value) ? stream_get_contents($value) : (\is_scalar($value) ? (string) $value : '')) . "\n";
            }
        }

        return $dump;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function command(string $name, array $input = [], bool $interactive = true): CommandTester
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find($name));
        $tester->execute($input, ['interactive' => $interactive]);

        return $tester;
    }

    private function lookup(): UserLookup
    {
        $lookup = self::getContainer()->get(UserLookup::class);
        self::assertInstanceOf(UserLookup::class, $lookup);

        return $lookup;
    }
}
