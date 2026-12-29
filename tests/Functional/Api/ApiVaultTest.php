<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Entity\Vault\Vault;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\Tests\App\Entity\Note;
use CrudKit\Bundle\Vault\VaultManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;

/**
 * What the server accepts and refuses. The encryption itself: tests/js/vault.test.mjs.
 */
final class ApiVaultTest extends HeadlessApiTestCase
{
    /** Made by crypto.js, with its code */
    private const string PUBLIC_KEY = 'MIICIjANBgkqhkiG9w0BAQEFAAOCAg8AMIICCgKCAgEAzvPSs9cCNnJ-lU5brxqbidwJBUhQUgpNHyZRHwxu1gzj52zZtX_vO0wZPgZH0A1U8Z'
        . '957JShS4a2iTOokaSxEiflgDNoSX4sj-Zj0oayj1zYxDT3Y6P_w8NSCkb4sDPx9rWYONnB0KjU_ClekRTleI_KyJZeQutCxHCxWrNlqefME9CP'
        . 'IWtpAlMFHtrJa0WTNtqfsChNRgfWlW_35KCwvgdZoKCb9tUUlHUbbZj370yjyuyLbv-Q_9DN5kubBZggANO3RiMO6BVz6Cf3Oyja_dy8NwsbuE'
        . 'qWVMIaY-zwEuEG0CnmYqS9CThrxz8WQKwajHl1Nt9sKYIecVDtG6zn7kg2eayCp3ku51n3XWarewjTEodRU1yDDjzqJm-TLQc7oeeFW4W9sCLC'
        . 'dVsLM2p71DhFdIdoXvY2-KESNIclZMVNzRtmaXEOjSBlUSC8RJKg70RZEbvuMDQ87SuWBOe5aEtUfscF3AMumiSf8M7ggTWj-Ge5HBBzGLldSh'
        . 'j6BMTTZ-nhDuDXeeDONe3SlNtU2DkU23yzsNBolZFkMnpAGujXg2R0opvSvwgvXUlGe6j2g_Zn8vwO_kqlDDzm2gjou4ed8yHWXTKYq8Vc3vqE'
        . 'q2SldGxKJVFtff-sOU3tfVUbqQ908QcbGp2B6SKlQ9tKRFKyAjB4hRUUopYxY9KUS3UCAwEAAQ';
    private const string CODE = 'DTFX7-D7P7M-KH4NE-G3YT5-RRJOH';

    public function testVaultIsKeptAsTheBrowserMadeIt(): void
    {
        $token = $this->logIn($this->user());
        self::assertNull($this->call('GET', '/account/vault/state', token: $token)['vault'] ?? null);

        $payload = self::payload(self::PUBLIC_KEY);
        $this->call('POST', '/account/vault/create', $payload, $token);
        self::assertResponseStatusCodeSame(204);
        $vault = $this->call('GET', '/account/vault/state', token: $token)['vault'] ?? null;
        self::assertIsArray($vault);
        self::assertSame([$payload['public_key'], $payload['private_key'], [$payload['key']]], [$vault['public_key'] ?? null, $vault['private_key'] ?? null, $vault['keys'] ?? null]);
        // The server and the browser compute the same code
        self::assertSame(str_replace('-', '', self::CODE), $this->entityManager()->getRepository(Vault::class)->findOneBy([])?->getCode());

        // Never replaced: that would lose the data
        $this->call('POST', '/account/vault/create', self::payload(), $token);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function malformed(): iterable
    {
        $blob = self::blob();
        yield 'weak derivation' => ['private_key', ['iterations' => 1000] + $blob];
        yield 'no recovery' => ['recovery_key', null];
        yield 'key in clear' => ['key', ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => str_repeat('A', 43)]];
        yield 'short public key' => ['public_key', 'abc'];
    }

    #[DataProvider('malformed')]
    public function testMalformedVaultIsRefused(string $field, mixed $value): void
    {
        $data = $this->call('POST', '/account/vault/create', [$field => $value] + self::payload(), $this->logIn($this->user()));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('"field":"' . $field . '"', (string) json_encode($data));
        self::assertSame(0, $this->entityManager()->getRepository(Vault::class)->count([]));
    }

    public function testOnlyThePersonAllowedGetsTheKeysUntilTheyAreRemoved(): void
    {
        [$ada, $adaToken, $key] = $this->withVault();
        [$bob, $bobToken] = $this->withVault();
        [, $eveToken] = $this->withVault();
        $url = '/account/vault/keys/' . $ada->getId();
        $this->call('GET', $url, token: $bobToken);
        self::assertResponseStatusCodeSame(404);

        $code = $this->vaultCode($bob);
        $found = $this->call('POST', '/account/vault/readers/look-up', ['code' => strtolower($code)], $adaToken);
        self::assertSame($bob->getId()->toRfc4122(), $found['id'] ?? null);
        self::assertArrayNotHasKey('email', $found);
        $wrapped = self::text(683);
        $this->call('POST', '/account/vault/readers', ['code' => $code, 'keys' => [['id' => $key, 'wrapped' => $wrapped]], 'proof' => self::pair(), 'until' => null], $adaToken);
        self::assertResponseStatusCodeSame(204);

        self::assertSame(['keys' => [['id' => $key, 'wrapped' => $wrapped]]], $this->call('GET', $url, token: $bobToken));
        $this->call('GET', $url, token: $eveToken);
        self::assertResponseStatusCodeSame(404);
        // One way only
        $this->call('GET', '/account/vault/keys/' . $bob->getId(), token: $adaToken);
        self::assertResponseStatusCodeSame(404);

        // The one allowed cannot remove nor pass it on: these calls are about their own vault
        $this->call('POST', '/account/vault/readers/' . $bob->getId() . '/remove', [], $bobToken);
        self::assertResponseStatusCodeSame(422);

        $new = ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => self::pair()];
        $this->call('POST', '/account/vault/readers/' . $bob->getId() . '/remove', ['key' => $new, 'readers' => []], $adaToken);
        self::assertResponseStatusCodeSame(204);
        $this->call('GET', $url, token: $bobToken);
        self::assertResponseStatusCodeSame(404);
        $vault = $this->call('GET', '/account/vault/state', token: $adaToken)['vault'] ?? null;
        self::assertIsArray($vault);
        self::assertSame($new['id'], $vault['current_key'] ?? null);
        self::assertCount(2, (array) ($vault['keys'] ?? []));

        $actions = array_map(static fn (AuditEntry $entry): string => $entry->getAction()->value, $this->entityManager()->getRepository(AuditEntry::class)->findBy(['entityType' => 'vault_reader'], ['id' => 'ASC']));
        self::assertSame(['create', 'delete'], $actions);
    }

    public function testNewKeyMustReachEveryoneWhoRemains(): void
    {
        [$ada, $adaToken, $key] = $this->withVault();
        [$bob] = $this->withVault();
        [$eve] = $this->withVault();
        foreach ([$bob, $eve] as $reader) {
            $this->call('POST', '/account/vault/readers', ['code' => $this->vaultCode($reader), 'keys' => [['id' => $key, 'wrapped' => self::text(683)]], 'proof' => self::pair()], $adaToken);
            self::assertResponseStatusCodeSame(204);
        }

        $this->call('POST', '/account/vault/readers/' . $bob->getId() . '/remove', ['key' => ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => self::pair()], 'readers' => []], $adaToken);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(3, $this->connectionCount('core_vault_key', $ada));
    }

    public function testPermissionEndsOnItsDate(): void
    {
        [$ada, $adaToken, $key] = $this->withVault();
        [$bob, $bobToken] = $this->withVault();
        $body = ['code' => $this->vaultCode($bob), 'keys' => [['id' => $key, 'wrapped' => self::text(683)]], 'proof' => self::pair()];
        $this->call('POST', '/account/vault/readers', $body + ['until' => '2020-01-01'], $adaToken);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', '/account/vault/readers', $body + ['until' => new \DateTimeImmutable('+3 days')->format('Y-m-d')], $adaToken);
        self::assertResponseStatusCodeSame(204);
        $this->call('GET', '/account/vault/keys/' . $ada->getId(), token: $bobToken);
        self::assertResponseIsSuccessful();

        $this->entityManager()->createQuery('UPDATE ' . VaultReader::class . ' r SET r.expiresAt = :past')->setParameter('past', new \DateTimeImmutable('-1 second'))->execute();
        $this->entityManager()->clear();
        $this->call('GET', '/account/vault/keys/' . $ada->getId(), token: $bobToken);
        self::assertResponseStatusCodeSame(404);
        $state = $this->call('GET', '/account/vault/state', token: $adaToken);
        self::assertSame([[], [$bob->getId()->toRfc4122()]], [$state['readers'] ?? null, $state['ended'] ?? null]);
        $manager = self::getContainer()->get(VaultManager::class);
        self::assertInstanceOf(VaultManager::class, $manager);
        self::assertFalse($manager->canRead($bob, $ada));

        // The browser of the owner then changes the key
        $this->call('POST', '/account/vault/readers/' . $bob->getId() . '/remove', ['key' => ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => self::pair()], 'readers' => []], $adaToken);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->call('GET', '/account/vault/state', token: $adaToken)['ended'] ?? null);
    }

    public function testIncompletePermissionIsRefused(): void
    {
        [$ada, $adaToken] = $this->withVault();
        [$bob] = $this->withVault();

        foreach ([$this->vaultCode($ada), 'ABCDE', ''] as $code) {
            $this->call('POST', '/account/vault/readers/look-up', ['code' => $code], $adaToken);
            self::assertResponseStatusCodeSame(422);
        }
        $this->call('POST', '/account/vault/readers', ['code' => $this->vaultCode($bob), 'keys' => [], 'proof' => self::pair()], $adaToken);
        self::assertResponseStatusCodeSame(422);
    }

    public function testVaultNeedsALoginOfItsOwner(): void
    {
        [$ada] = $this->withVault();
        $this->call('GET', '/account/vault/state');
        self::assertResponseStatusCodeSame(401);

        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        $user = $this->entityManager()->find($ada::class, $ada->getId());
        self::assertInstanceOf(AbstractUser::class, $user);
        $this->call('GET', '/account/vault/state', token: $tokens->create($user, 'ERP')[1]);
        self::assertResponseStatusCodeSame(403);

        // Nor whoever uses the account
        $admin = $this->user(['ROLE_SUPER_ADMIN']);
        $as = $this->call('POST', '/impersonation/' . $ada->getId(), ['code' => substr($ada->getEmail(), 0, 6)], $this->logIn($admin))['token'] ?? null;
        self::assertIsString($as);
        foreach (['state', 'keys/' . $ada->getId()] as $path) {
            $this->call('GET', '/account/vault/' . $path, token: $as);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testResourceTakesValuesSealedByTheirAuthorOnly(): void
    {
        [$ada, $adaToken, $key] = $this->withVault(['ROLE_NOTES', 'ROLE_API']);
        [$bob, $bobToken, $bobKey] = $this->withVault(['ROLE_NOTES', 'ROLE_API']);
        $value = self::sealed($ada, $key);

        $refused = ['in clear', self::sealed($bob, $bobKey), self::sealed($ada, Uuid::v4()->toRfc4122())];
        foreach ($refused as $content) {
            $this->call('POST', '/note', ['title' => 'Mine', 'content' => $content], $adaToken);
            self::assertResponseStatusCodeSame(422);
        }
        $created = $this->call('POST', '/note', ['title' => 'Mine', 'content' => $value], $adaToken);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($value, $created['content'] ?? null);
        self::assertIsString($created['id'] ?? null);
        $url = '/note/' . $created['id'];

        // Someone else edits the rest, not that
        $this->call('PATCH', $url, ['title' => 'Renamed'], $bobToken);
        self::assertResponseIsSuccessful();
        foreach ([null, '', self::sealed($bob, $bobKey)] as $content) {
            $this->call('PATCH', $url, ['content' => $content], $bobToken);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame($value, $this->call('GET', $url, token: $adaToken)['content'] ?? null);
        $this->call('PATCH', $url, ['content' => null], $adaToken);
        self::assertResponseIsSuccessful();

        foreach ($this->entityManager()->getRepository(AuditEntry::class)->findBy(['entityType' => 'note']) as $entry) {
            self::assertStringNotContainsString('s1.', (string) json_encode($entry->getChanges()));
        }
    }

    public function testRenewalChangesEverySecretAndEndsEveryAccess(): void
    {
        [$ada, $adaToken, $key] = $this->withVault();
        [$bob, $bobToken, $bobKey] = $this->withVault();
        // Each lets the other read
        $this->allow($adaToken, $bob, $key);
        $this->allow($bobToken, $ada, $bobKey);
        $former = $this->vaultCode($ada);

        $payload = ['keys' => [['id' => $key, 'wrapped' => self::pair()]]] + self::payload();
        $this->call('POST', '/account/vault/renew', $payload, $adaToken);
        self::assertResponseStatusCodeSame(204);

        $state = $this->call('GET', '/account/vault/state', token: $adaToken);
        self::assertIsArray($state['vault'] ?? null);
        self::assertSame([$payload['public_key'], $payload['private_key'], $payload['recovery_key'], $payload['key']['id']], [$state['vault']['public_key'] ?? null, $state['vault']['private_key'] ?? null, $state['vault']['recovery_key'] ?? null, $state['vault']['current_key'] ?? null]);
        self::assertSame([$payload['key'], ...$payload['keys']], $state['vault']['keys'] ?? null);
        self::assertSame([[], [], []], [$state['readers'] ?? null, $state['ended'] ?? null, $state['owners'] ?? null]);
        self::assertNotSame($former, $this->vaultCode($ada));

        foreach ([[$ada, $bobToken], [$bob, $adaToken]] as [$owner, $token]) {
            $this->call('GET', '/account/vault/keys/' . $owner->getId(), token: $token);
            self::assertResponseStatusCodeSame(404);
        }
        // Ada could open his key: his browser is told to change it
        self::assertSame([$ada->getId()->toRfc4122()], $this->call('GET', '/account/vault/state', token: $bobToken)['ended'] ?? null);
        $this->call('POST', '/account/vault/readers/look-up', ['code' => $former], $bobToken);
        self::assertResponseStatusCodeSame(422);
    }

    public function testRenewalNeedsEveryFormerKeyAndNewOnes(): void
    {
        [$ada, $token, $key] = $this->withVault();
        $before = $this->call('GET', '/account/vault/state', token: $token);
        self::assertIsArray($before['vault'] ?? null);
        $public = $before['vault']['public_key'] ?? null;
        $kept = [['id' => $key, 'wrapped' => self::pair()]];

        $refused = [
            'a key forgotten' => ['keys' => []] + self::payload(),
            'a key of someone else' => ['keys' => [...$kept, ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => self::pair()]]] + self::payload(),
            'the same pair' => ['keys' => $kept, 'public_key' => $public] + self::payload(),
            'the same key' => ['keys' => $kept, 'key' => $kept[0]] + self::payload(),
            'a weak derivation' => ['keys' => $kept, 'private_key' => ['iterations' => 1000] + self::blob()] + self::payload(),
            'a field too many' => ['keys' => $kept, 'user' => 'x'] + self::payload(),
        ];
        foreach ($refused as $case => $payload) {
            $this->call('POST', '/account/vault/renew', $payload, $token);
            self::assertResponseStatusCodeSame(422, $case);
        }
        self::assertSame($before, $this->call('GET', '/account/vault/state', token: $token));

        $this->call('POST', '/account/vault/renew', ['keys' => $kept] + self::payload(), $this->logIn($this->user()));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->connectionCount('core_vault_key', $ada));
    }

    public function testFormerKeyStaysUntilEveryValueIsSealedAgain(): void
    {
        [$ada, $token, $key] = $this->withVault(['ROLE_NOTES', 'ROLE_API']);
        [$bob, , $bobKey] = $this->withVault();
        $mine = [];
        foreach (range(0, 101) as $i) {
            $mine[] = $this->note(self::sealed($ada, $key), 'Mine ' . $i);
        }
        $other = $this->note($foreign = self::sealed($bob, $bobKey), 'Not mine');
        $this->entityManager()->flush();
        $renewed = ['keys' => [['id' => $key, 'wrapped' => self::pair()]]] + self::payload();
        $this->call('POST', '/account/vault/renew', $renewed, $token);
        self::assertResponseStatusCodeSame(204);
        $current = $renewed['key']['id'];

        $first = $this->reseal($token);
        self::assertCount(100, $first['values']);
        // Cut here: nothing is lost
        self::assertSame(2, $this->connectionCount('core_vault_key', $ada));

        $seen = [];
        $answer = $first;
        while ([] !== $answer['values']) {
            $values = [];
            foreach ($answer['values'] as ['id' => $id, 'value' => $value]) {
                $seen[] = $value;
                $values[] = ['id' => $id, 'from' => self::header($value), 'to' => self::sealed($ada, $current)];
            }
            $answer = $this->reseal($token, $values, $answer['after']);
        }
        self::assertSame(['values' => [], 'after' => null, 'left' => 0], $answer);
        self::assertCount(102, array_unique($seen));
        self::assertNotContains($foreign, $seen);

        $this->entityManager()->clear();
        foreach ($mine as $id) {
            self::assertStringStartsWith('s1.' . $ada->getId() . '.' . $current . '.', (string) $this->entityManager()->find(Note::class, $id)?->getContent());
        }
        self::assertSame($foreign, $this->entityManager()->find(Note::class, $other)?->getContent());
        self::assertSame(1, $this->connectionCount('core_vault_key', $ada));
    }

    public function testResealRefusesWhatIsNotTheSameValueSealedAgain(): void
    {
        [$ada, $token, $key] = $this->withVault();
        [$bob, $bobToken, $bobKey] = $this->withVault();
        $id = $this->note($value = self::sealed($ada, $key));
        $this->entityManager()->flush();
        $renewed = ['keys' => [['id' => $key, 'wrapped' => self::pair()]]] + self::payload();
        $this->call('POST', '/account/vault/renew', $renewed, $token);
        $current = $renewed['key']['id'];
        $reference = $this->reseal($token)['values'][0]['id'] ?? '';
        $good = ['id' => $reference, 'from' => self::header($value), 'to' => self::sealed($ada, $current)];

        $refusals = [
            'in clear' => ['to' => 'in clear'] + $good,
            'under the former key' => ['to' => self::sealed($ada, $key)] + $good,
            'of someone else' => ['to' => self::sealed($bob, $bobKey)] + $good,
            'over a value of someone else' => ['from' => self::header(self::sealed($bob, $bobKey))] + $good,
            'over anything' => ['from' => ''] + $good,
            'unknown column' => ['id' => 'title.' . $id] + $good,
            'malformed id' => ['id' => strstr($reference, '.', true) . ".1' OR 1=1"] + $good,
            'nothing' => [],
        ];
        foreach ($refusals as $case => $refused) {
            $this->call('POST', '/account/vault/reseal', ['values' => [$refused], 'after' => null], $token);
            self::assertResponseStatusCodeSame(422, $case);
        }
        foreach ([['values' => 'x'], ['after' => 3], ['after' => 'x'], ['values' => array_fill(0, 101, $good)]] as $malformed) {
            $this->call('POST', '/account/vault/reseal', $malformed, $token);
            self::assertResponseStatusCodeSame(422);
        }
        // Bob, with a value of his own, aimed at the item of Ada
        $this->call('POST', '/account/vault/reseal', ['values' => [['from' => self::header($value), 'to' => self::sealed($bob, $bobKey)] + $good], 'after' => null], $bobToken);
        self::assertResponseStatusCodeSame(422);
        // A value that changed meanwhile is not overwritten, nor is a longer text let in
        $this->reseal($token, [['from' => self::header(self::sealed($ada, $key))] + $good]);
        $this->reseal($token, [['to' => $good['to'] . self::text(1000)] + $good]);
        self::assertSame($value, $this->entityManager()->getConnection()->fetchOne('SELECT content FROM note WHERE id = ?', [$id]));

        // One that does not open keeps its key, whatever the browser says
        self::assertSame(['values' => [], 'after' => null, 'left' => 1], $this->reseal($token, [], $reference));
        self::assertSame(2, $this->connectionCount('core_vault_key', $ada));
    }

    public function testStartingOverRemovesEveryKey(): void
    {
        [$ada, $token] = $this->withVault();
        $this->call('POST', '/account/vault/reset', [], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call('POST', '/account/vault/reset', ['confirm' => true], $token);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->connectionCount('core_vault_key', $ada));
    }

    /**
     * @param list<string> $roles
     *
     * @return array{AbstractUser, string, string} the user, a login token and the id of their key
     */
    private function withVault(array $roles = []): array
    {
        $user = $this->user($roles);
        $token = $this->logIn($user);
        $payload = self::payload();
        $this->call('POST', '/account/vault/create', $payload, $token);
        self::assertResponseStatusCodeSame(204);

        return [$user, $token, $payload['key']['id']];
    }

    private function allow(string $token, AbstractUser $reader, string $key): void
    {
        $this->call('POST', '/account/vault/readers', ['code' => $this->vaultCode($reader), 'keys' => [['id' => $key, 'wrapped' => self::text(683)]], 'proof' => self::pair()], $token);
        self::assertResponseStatusCodeSame(204);
    }

    private function note(string $content, string $title = 'Note'): string
    {
        $note = new Note();
        $note->setTitle($title);
        $note->setContent($content);
        $this->entityManager()->persist($note);

        return $note->getId()->toRfc4122();
    }

    /**
     * @param list<array<string, string>> $values
     *
     * @return array{values: list<array{id: string, value: string}>, after: string|null, left: int}
     */
    private function reseal(string $token, array $values = [], ?string $after = null): array
    {
        $answer = $this->call('POST', '/account/vault/reseal', ['values' => $values, 'after' => $after], $token);
        self::assertResponseIsSuccessful();

        /** @var array{values: list<array{id: string, value: string}>, after: string|null, left: int} $answer */
        return $answer;
    }

    /**
     * A sealed value up to its random vector: what names it.
     */
    private static function header(string $value): string
    {
        return substr($value, 0, (int) strrpos($value, '.') + 1);
    }

    private function vaultCode(AbstractUser $user): string
    {
        $vault = $this->entityManager()->getRepository(Vault::class)->findOneBy(['user' => $user]);
        self::assertInstanceOf(Vault::class, $vault);

        return $vault->getCode();
    }

    private function connectionCount(string $table, AbstractUser $owner): int
    {
        $count = $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE owner_id = ?', [$owner->getId()->toRfc4122()]);
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @return array{public_key: string, private_key: array<string, int|string>, recovery_key: array<string, int|string>, key: array{id: string, wrapped: string}}
     */
    private static function payload(?string $publicKey = null): array
    {
        return [
            'public_key' => $publicKey ?? self::text(734),
            'private_key' => self::blob(),
            'recovery_key' => self::blob(),
            'key' => ['id' => Uuid::v4()->toRfc4122(), 'wrapped' => self::pair()],
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private static function blob(): array
    {
        return ['salt' => self::text(22), 'iterations' => 600000, 'iv' => self::text(16), 'data' => self::text(4392)];
    }

    private static function pair(): string
    {
        return self::text(16) . '.' . self::text(64);
    }

    private static function sealed(AbstractUser $owner, string $key): string
    {
        return 's1.' . $owner->getId()->toRfc4122() . '.' . $key . '.' . self::pair();
    }

    /**
     * @param positive-int $length
     */
    private static function text(int $length): string
    {
        return substr(strtr(base64_encode(random_bytes($length)), '+/', '-_'), 0, $length);
    }
}
