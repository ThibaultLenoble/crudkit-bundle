<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;

/**
 * The tests application replaces the policy (ConsentPolicy): the user gives a code.
 */
final class ApiImpersonationTest extends HeadlessApiTestCase
{
    public function testAccountIsUsedWithTheConsentOfTheUser(): void
    {
        $admin = $this->user(['ROLE_SUPER_ADMIN']);
        $target = $this->user(['ROLE_ADMIN', 'ROLE_API']);
        $token = $this->logIn($admin);
        $url = '/impersonation/' . $target->getId();

        $this->call('POST', $url, [], $token);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', $url, ['code' => 'wrong'], $token);
        self::assertResponseStatusCodeSame(422);
        $as = $this->impersonate($target, $token);

        $account = $this->call('GET', '/account', token: $as);
        self::assertSame([$target->getEmail(), true], [$account['email'] ?? null, $account['impersonated'] ?? null]);
        self::assertFalse($this->call('GET', '/account', token: $token)['impersonated'] ?? null);
        // With the rights of the user only
        $this->call('GET', '/security/users', token: $as);
        self::assertResponseStatusCodeSame(403);

        $this->call('POST', '/product', ['name' => 'Lamp', 'price' => 10], $as);
        self::assertResponseStatusCodeSame(201);
        $entry = $this->entityManager()->getRepository(AuditEntry::class)->findOneBy(['entityType' => 'product']);
        self::assertInstanceOf(AuditEntry::class, $entry);
        self::assertSame([$admin->getEmail(), $target->getEmail()], [$entry->getActor(), $entry->getActingAs()]);

        $this->call('POST', '/account/logout', token: $as);
        self::assertResponseStatusCodeSame(204);
        $this->call('GET', '/account', token: $as);
        self::assertResponseStatusCodeSame(401);
        $this->call('GET', '/account', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->entityManager()->getRepository(AuditEntry::class)->count(['action' => 'impersonate_end']));
    }

    public function testSecurityOfTheAccountIsOutOfReach(): void
    {
        $target = $this->user(['ROLE_ADMIN']);
        $as = $this->impersonate($target, $this->logIn($this->user(['ROLE_SUPER_ADMIN'])));

        foreach (['password', 'sessions/close-others', 'two-factor/start', 'two-factor/enable', 'two-factor/disable'] as $path) {
            $this->call('POST', '/account/' . $path, ['current' => self::PASSWORD, 'password' => self::NEW_PASSWORD], $as);
            self::assertResponseStatusCodeSame(403, $path);
        }
        $this->call('GET', '/account/tokens', token: $as);
        self::assertResponseStatusCodeSame(403);
        $this->call('PATCH', '/account', ['locale' => 'fr'], $as);
        self::assertResponseStatusCodeSame(403);
        // Nor someone else from there
        $this->call('POST', '/impersonation/' . $this->user()->getId(), ['code' => 'x'], $as);
        self::assertResponseStatusCodeSame(403);
    }

    public function testRefusals(): void
    {
        $target = $this->user();
        $url = '/impersonation/' . $target->getId();
        $code = ['code' => substr($target->getEmail(), 0, 6)];
        $admin = $this->user(['ROLE_SUPER_ADMIN']);
        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        [, $personal] = $tokens->create($admin, 'ERP');

        $this->call('POST', $url, $code);
        self::assertResponseStatusCodeSame(401);
        $this->call('POST', $url, $code, $this->logIn($this->user(['ROLE_ADMIN', 'ROLE_API'])));
        self::assertResponseStatusCodeSame(403);

        $other = $this->user(['ROLE_SUPER_ADMIN']);
        $this->call('POST', '/impersonation/' . $other->getId(), ['code' => substr($other->getEmail(), 0, 6)], $this->logIn($admin));
        self::assertResponseStatusCodeSame(403);

        $this->call('POST', $url, $code, $personal);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTokenDiesWithTheRightsOfTheImpersonator(): void
    {
        $admin = $this->user(['ROLE_SUPER_ADMIN']);
        $target = $this->user(['ROLE_ADMIN']);
        $as = $this->impersonate($target, $this->logIn($admin));

        $admin = $this->entityManager()->find($admin::class, $admin->getId());
        self::assertInstanceOf(AbstractUser::class, $admin);
        $admin->setRoles(['ROLE_ADMIN']);
        $this->entityManager()->flush();
        $this->call('GET', '/account', token: $as);
        self::assertResponseStatusCodeSame(401);
        $admin->setRoles(['ROLE_SUPER_ADMIN'])->setEnabled(false);
        $this->entityManager()->flush();
        $this->call('GET', '/account', token: $as);
        self::assertResponseStatusCodeSame(401);
    }

    public function testCodesAreThrottled(): void
    {
        $token = $this->logIn($this->user(['ROLE_SUPER_ADMIN']));
        $target = $this->user();
        for ($i = 0; $i < 10; ++$i) {
            $this->call('POST', '/impersonation/' . $target->getId(), ['code' => 'wrong'], $token);
            self::assertResponseStatusCodeSame(422);
        }

        $this->call('POST', '/impersonation/' . $target->getId(), ['code' => substr($target->getEmail(), 0, 6)], $token);

        self::assertResponseStatusCodeSame(429);
    }

    private function impersonate(AbstractUser $target, string $token): string
    {
        $data = $this->call('POST', '/impersonation/' . $target->getId(), ['code' => substr($target->getEmail(), 0, 6)], $token);
        self::assertResponseStatusCodeSame(201);
        self::assertIsString($data['token'] ?? null);

        return $data['token'];
    }
}
