<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\Tests\App\Entity\Document;
use CrudKit\Bundle\Tests\App\Entity\Folder;
use CrudKit\Bundle\Tests\App\Entity\User;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Items with an #[Owner]: every way to reach those of someone else is refused.
 */
final class ApiOwnershipTest extends HeadlessApiTestCase
{
    private const array ROLES = ['ROLE_NOTES', 'ROLE_API'];

    private User $ada;
    private Document $secret;
    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ada = $this->person();
        $this->folder = new Folder()->setOwner($this->ada)->setTitle('Folder of Ada');
        $this->secret = new Document()->setOwner($this->ada)->setTitle('Diary of Ada')->setFolder($this->folder);
        $this->save($this->folder, $this->secret);
    }

    /**
     * @param list<string> $roles
     */
    #[TestWith([['ROLE_NOTES', 'ROLE_API']])]
    #[TestWith([['ROLE_SUPER_ADMIN']])]
    public function testNobodyElseReachesAnItem(array $roles): void
    {
        $eve = $this->person($roles);
        $mine = new Document()->setOwner($eve)->setTitle('Diary of Eve');
        $this->save($mine);
        $token = $this->logIn($eve);

        // The list, its search, its filter by an item of someone else, its count
        $list = $this->call('GET', '/document', token: $token);
        self::assertSame([['Diary of Eve'], 1], [self::titles($list), $list['total'] ?? null]);
        self::assertSame(0, $this->call('GET', '/document?q=Ada', token: $token)['total'] ?? null);
        $filtered = $this->call('GET', '/document?f[folder][]=' . $this->folder->getId(), token: $token);
        self::assertSame(['Diary of Eve'], self::titles($filtered));
        self::assertSame(1, $this->call('GET', '/document?perPage=10&page=2', token: $token)['total'] ?? null);

        // Same answer as for an item that does not exist
        $url = '/document/' . $this->secret->getId();
        foreach ([['GET', null], ['PATCH', ['title' => 'Mine now']], ['DELETE', null]] as [$method, $body]) {
            $this->call($method, $url, $body, $token);
            self::assertResponseStatusCodeSame(404);
        }
        foreach ([['action' => 'delete'], ['action' => 'edit', 'values' => ['title' => 'Mine now']]] as $bulk) {
            self::assertSame(['count' => 0], $this->call('POST', '/document/bulk', ['ids' => [(string) $this->secret->getId()]] + $bulk, $token));
        }
        $this->entityManager()->clear();
        self::assertSame('Diary of Ada', $this->entityManager()->find(Document::class, $this->secret->getId())?->getTitle());
    }

    public function testItemsOfOthersAreNeitherOfferedNorAcceptedInAForm(): void
    {
        $eve = $this->person();
        $own = new Folder()->setOwner($eve)->setTitle('Folder of Eve');
        $this->save($own);
        $token = $this->logIn($eve);

        $found = $this->call('GET', '/autocomplete/document/folder?q=folder', token: $token);
        self::assertSame(['items' => [['id' => (string) $own->getId(), 'label' => 'Folder of Eve']], 'more' => false], $found);

        // AutocompleteType, then EntityType
        foreach (['folder', 'copy'] as $field) {
            $this->call('POST', '/document', ['title' => 'x', $field => (string) $this->folder->getId()], $token);
            self::assertResponseStatusCodeSame(422);
            $this->call('POST', '/document', ['title' => 'x', $field => (string) $own->getId()], $token);
            self::assertResponseStatusCodeSame(201);
        }
    }

    public function testNewItemBelongsToWhoCreatesIt(): void
    {
        $eve = $this->person();
        $token = $this->logIn($eve);
        $this->call('POST', '/document', ['title' => 'For Ada', 'owner' => (string) $this->ada->getId()], $token);
        self::assertResponseStatusCodeSame(422);

        $id = $this->call('POST', '/document', ['title' => 'Mine'], $token)['id'] ?? null;
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->entityManager()->find(Document::class, $id)?->getOwner()?->getId()->equals($eve->getId()));
    }

    public function testSomeoneAllowedByTheOwnerReadsWithoutChanging(): void
    {
        $bob = $this->person();
        $mandate = new VaultReader($this->ada, $bob, 'proof');
        $this->save($mandate, new Document()->setOwner($bob)->setTitle('Diary of Bob'));
        $token = $this->logIn($bob);
        $url = '/document/' . $this->secret->getId();

        $list = $this->call('GET', '/document?q=diary', token: $token);
        self::assertEqualsCanonicalizing(['Diary of Ada', 'Diary of Bob'], self::titles($list));
        self::assertStringNotContainsString('__', (string) json_encode($list));
        $this->call('GET', $url, token: $token);
        self::assertResponseIsSuccessful();
        foreach ([['PATCH', $url, ['title' => 'x']], ['DELETE', $url, null], ['POST', '/document/bulk', ['action' => 'delete', 'ids' => [(string) $this->secret->getId()]]]] as [$method, $path, $body]) {
            $this->call($method, $path, $body, $token);
            self::assertResponseStatusCodeSame(403);
        }

        // One way only, and not for whoever uses the account of Bob
        self::assertSame(['Diary of Ada'], self::titles($this->call('GET', '/document', token: $this->logIn($this->ada))));
        $as = $this->call('POST', '/impersonation/' . $bob->getId(), ['code' => substr($bob->getEmail(), 0, 6)], $this->logIn($this->person(['ROLE_SUPER_ADMIN'])))['token'] ?? null;
        self::assertIsString($as);
        self::assertSame(['Diary of Bob'], self::titles($this->call('GET', '/document', token: $as)));

        // Until the date it was given for
        $this->entityManager()->createQuery('UPDATE ' . VaultReader::class . ' r SET r.expiresAt = :past')->setParameter('past', new \DateTimeImmutable('-1 second'))->execute();
        $this->entityManager()->clear();
        self::assertSame(['Diary of Bob'], self::titles($this->call('GET', '/document', token: $token)));
        $this->call('GET', $url, token: $token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testActivityLogTellsNothingOfTheItem(): void
    {
        $token = $this->logIn($this->ada);
        $url = '/document/' . $this->secret->getId();
        $this->call('PATCH', $url, ['title' => 'Renamed by Ada'], $token);
        $this->call('DELETE', $url, token: $token);
        self::assertResponseStatusCodeSame(204);

        $entries = $this->entityManager()->getRepository(AuditEntry::class)->findBy(['entityType' => 'document']);
        self::assertCount(3, $entries);
        foreach ($entries as $entry) {
            self::assertNull($entry->getEntityLabel());
            self::assertStringNotContainsString('Ada', (string) json_encode($entry->getChanges()));
        }
    }

    /**
     * @param list<string> $roles
     */
    private function person(array $roles = self::ROLES): User
    {
        $user = $this->user($roles);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function save(object ...$items): void
    {
        foreach ($items as $item) {
            $this->entityManager()->persist($item);
        }
        $this->entityManager()->flush();
    }

    /**
     * @param array<mixed> $list
     *
     * @return list<mixed>
     */
    private static function titles(array $list): array
    {
        self::assertIsArray($list['items'] ?? null);

        return array_column($list['items'], 'title');
    }
}
