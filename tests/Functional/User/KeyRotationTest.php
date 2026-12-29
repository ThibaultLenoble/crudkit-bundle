<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\UserLookup;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * After an intrusion: a new master key (test_encryption, then test_rotated), and everybody out.
 */
final class KeyRotationTest extends KernelTestCase
{
    use TestHelpers;

    private const string FORMER = 'sodium://default?keys[app]=dGVzdHMtb25seS1tYXN0ZXIta2V5LTMyLWJ5dGVzISE';
    private const string UNKNOWN = 'sodium://default?keys[app]=dGVzdHMtb25seS1vdGhlci1rZXktMzItYnl0ZXMhISE';

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test_encryption']);
        $schema = new SchemaTool($this->entityManager());
        $metadata = $this->entityManager()->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);
    }

    public function testValuesOpenWithTheNewKeyOnly(): void
    {
        $this->people(3);
        $former = $this->rows();

        $this->useNewKey();
        self::assertSame(Command::SUCCESS, $this->command('core:encryption:rotate-key', ['former' => self::FORMER])->getStatusCode());
        $rotated = $this->rows();
        self::assertSame(array_keys($former), array_keys($rotated));
        foreach ($former as $id => $row) {
            self::assertSame([], array_intersect($row, $rotated[$id] ?? []));
        }
        $this->assertReadable('ada1@example.com');

        // Again, after a cut for example: nothing left to do
        self::assertSame(Command::SUCCESS, $this->command('core:encryption:rotate-key', ['former' => self::FORMER])->getStatusCode());
        self::assertSame($rotated, $this->rows());

        // With the former key and index, nobody is found
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => 'test_encryption']);
        self::assertNull($this->lookup()->byEmail('ada1@example.com'));
    }

    public function testCutInTheMiddleItGoesOn(): void
    {
        $this->people(2);
        $former = $this->rows();
        $this->useNewKey();
        $this->command('core:encryption:rotate-key', ['former' => self::FORMER]);
        // One row as it was before
        $id = (string) array_key_first($former);
        $row = $former[$id] ?? [];
        $this->entityManager()->getConnection()->executeStatement(
            "UPDATE app_user SET email = decode(?, 'hex'), email_index = ?, first_name = decode(?, 'hex'), totp_secret = decode(?, 'hex') WHERE id = ?",
            [...array_values($row), $id],
        );

        $output = $this->command('core:encryption:rotate-key', ['former' => self::FORMER])->getDisplay();
        self::assertStringContainsString('1 row(s) encrypted again', $output);
        $this->assertReadable('ada0@example.com');
        $this->assertReadable('ada1@example.com');
    }

    public function testNothingChangesWithTheWrongKey(): void
    {
        $this->people(1);
        $before = $this->rows();

        // The new key is not configured yet
        self::assertSame(Command::FAILURE, $this->command('core:encryption:rotate-key', ['former' => self::FORMER])->getStatusCode());
        $this->useNewKey();
        $wrong = $this->command('core:encryption:rotate-key', ['former' => self::UNKNOWN]);
        self::assertSame(Command::FAILURE, $wrong->getStatusCode());
        self::assertStringContainsString('Neither key opens 3 value(s)', $wrong->getDisplay());
        self::assertSame(Command::FAILURE, $this->command('core:encryption:rotate-key', ['former' => 'sodium://default'])->getStatusCode());

        self::assertSame($before, $this->rows());
    }

    public function testEverybodyIsLoggedOut(): void
    {
        $this->people(2);
        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        $user = $this->lookup()->byEmail('ada0@example.com');
        self::assertInstanceOf(User::class, $user);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $user->setPassword($hasher->hashPassword($user, 'correct horse battery staple 42'));
        $this->entityManager()->flush();
        [, $plain] = $tokens->create($user, 'ERP');
        $session = clone $user;

        self::assertSame(Command::INVALID, $this->command('core:user:close-sessions', [], false)->getStatusCode());
        self::assertInstanceOf(ApiToken::class, $tokens->find($plain));

        self::assertSame(Command::SUCCESS, $this->command('core:user:close-sessions', ['--force' => true])->getStatusCode());
        $this->entityManager()->clear();
        self::assertNull($tokens->find($plain));
        $user = $this->lookup()->byEmail('ada0@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertFalse($session->isEqualTo($user));
        self::assertTrue($hasher->isPasswordValid($user, 'correct horse battery staple 42'));
        self::assertTrue($user->isTotpAuthenticationEnabled());

        $this->command('core:user:close-sessions', ['--force' => true, '--forget-credentials' => true]);
        $this->entityManager()->clear();
        $user = $this->lookup()->byEmail('ada0@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertFalse($hasher->isPasswordValid($user, 'correct horse battery staple 42'));
        self::assertFalse($user->isTotpAuthenticationEnabled());
        self::assertSame(0, $user->countBackupCodes());
    }

    private function people(int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $this->account([], 'ada' . $i . '@example.com')->setFirstName('Adelaide')->enableTotp('JBSWY3DPEHPK3PXP', ['hash']);
        }
        $this->entityManager()->flush();
    }

    private function useNewKey(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => 'test_rotated']);
    }

    private function assertReadable(string $email): void
    {
        $this->entityManager()->clear();
        $user = $this->lookup()->byEmail($email);
        self::assertInstanceOf(User::class, $user);
        self::assertSame([$email, 'Adelaide', 'JBSWY3DPEHPK3PXP'], [$user->getEmail(), $user->getFirstName(), $user->getTotpAuthenticationConfiguration()?->getSecret()]);
    }

    /**
     * What the table holds, by id.
     *
     * @return array<string, array<string, string>>
     */
    private function rows(): array
    {
        /** @var array<string, array<string, string>> $rows */
        $rows = $this->entityManager()->getConnection()->fetchAllAssociativeIndexed("SELECT id, encode(email, 'hex') AS email, email_index, encode(first_name, 'hex') AS first_name, encode(totp_secret, 'hex') AS totp_secret FROM app_user ORDER BY id");

        return $rows;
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
