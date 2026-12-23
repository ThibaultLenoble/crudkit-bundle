<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Audit;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\Functional\Resource\CrudTestCase;
use CrudKit\Bundle\User\UserManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class AuditLogTest extends CrudTestCase
{
    private const string PASSWORD = 'correct horse battery staple 42';

    public function testCreationThroughTheBackOfficeIsLogged(): void
    {
        $category = $this->category('Lighting');
        $this->logIn();

        $this->client->request('GET', '/admin/product/new');
        $this->client->submitForm('Save', ['product[name]' => 'Lamp', 'product[price]' => '2500', 'product[category]' => (string) $category->getId()]);

        $entries = $this->entries('product');
        self::assertCount(1, $entries);
        $entry = $entries[0];
        self::assertSame(AuditAction::Create, $entry->getAction());
        self::assertStringEndsWith('@example.com', (string) $entry->getActor());
        self::assertSame('127.0.0.1', $entry->getIp());
        $product = $this->entityManager()->getRepository(Product::class)->findOneBy(['name' => 'Lamp']);
        self::assertSame((string) $product?->getId(), $entry->getEntityId());
        self::assertSame(['new' => 'Lamp'], $entry->getChanges()['name'] ?? null);
        self::assertSame(['new' => 2500], $entry->getChanges()['price'] ?? null);
        // An association: the label of the item it points to
        self::assertSame(['new' => 'Lighting'], $entry->getChanges()['category'] ?? null);
    }

    public function testChangeKeepsOnlyWhatChanged(): void
    {
        $id = (string) $this->product('Lamp', 100)->getId();
        $this->logIn();

        $this->client->request('GET', '/admin/product/' . $id . '/edit');
        $this->client->submitForm('Save', ['product[price]' => '150']);

        $entries = $this->entries('product');
        self::assertCount(2, $entries);
        self::assertSame(AuditAction::Update, $entries[1]->getAction());
        self::assertSame($id, $entries[1]->getEntityId());
        self::assertSame(['price' => ['old' => 100, 'new' => 150]], $entries[1]->getChanges());
    }

    public function testDeletionKeepsTheLastValues(): void
    {
        $id = (string) $this->product('Lamp', 100)->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product/' . $id);
        $this->client->submit($crawler->filter('dialog.c-modal form')->form());

        $entries = $this->entries('product');
        $deletion = end($entries);
        self::assertInstanceOf(AuditEntry::class, $deletion);
        self::assertSame(AuditAction::Delete, $deletion->getAction());
        self::assertSame($id, $deletion->getEntityId());
        self::assertSame(['old' => 'Lamp'], $deletion->getChanges()['name'] ?? null);
        self::assertSame(['old' => 100], $deletion->getChanges()['price'] ?? null);
    }

    public function testSensitiveValuesAreNeverWritten(): void
    {
        $user = $this->users()->create('secret@example.com', self::PASSWORD, ['ROLE_ADMIN']);
        $firstHash = $user->getPassword();
        $this->users()->changePassword($user, 'another long passphrase 43');

        $entries = $this->entries('user');
        self::assertCount(2, $entries);
        // Not a Stringable: a user is named by its identifier
        self::assertSame('secret@example.com', $entries[0]->getEntityLabel());
        self::assertSame(['masked' => true], $entries[0]->getChanges()['password'] ?? null);
        self::assertSame(['password' => ['masked' => true]], $entries[1]->getChanges());

        $stored = json_encode($this->rawChanges(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString($firstHash, $stored);
        self::assertStringNotContainsString($user->getPassword(), $stored);
        self::assertStringNotContainsString('correct horse', $stored);
    }

    public function testToManyChangesListTheAddedAndRemovedItems(): void
    {
        $garden = $this->category('Garden');
        $kitchen = $this->category('Kitchen');
        $product = $this->product('Lamp')->addTag($garden);
        $this->entityManager()->flush();
        $product->removeTag($garden)->addTag($kitchen);
        $this->entityManager()->flush();

        $entries = $this->entries('product');
        self::assertCount(3, $entries);
        self::assertSame(['tags' => ['added' => ['Garden'], 'removed' => []]], $entries[1]->getChanges());
        self::assertSame(['tags' => ['added' => ['Kitchen'], 'removed' => ['Garden']]], $entries[2]->getChanges());
    }

    public function testResourceCanLeaveTheLog(): void
    {
        // CategoryResource: ->audit(false)
        $this->category('Garden');

        self::assertSame([], $this->entries('category'));
    }

    public function testLoginsAndFailedLoginsAreLogged(): void
    {
        $this->users()->create('person@example.com', self::PASSWORD, ['ROLE_ADMIN']);

        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => 'person@example.com', '_password' => 'wrong password']);
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => 'person@example.com', '_password' => self::PASSWORD]);

        $logins = array_values(array_filter($this->entries(), static fn (AuditEntry $entry): bool => null === $entry->getEntityType()));
        self::assertSame([AuditAction::LoginFailure, AuditAction::Login], array_map(static fn (AuditEntry $entry): AuditAction => $entry->getAction(), $logins));
        self::assertSame(['person@example.com', 'person@example.com'], array_map(static fn (AuditEntry $entry): ?string => $entry->getActor(), $logins));
    }

    public function testApiCallsAreNotLoggedAsLogins(): void
    {
        $user = $this->users()->create('robot@example.com', self::PASSWORD, ['ROLE_ADMIN', 'ROLE_API']);
        $manager = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $manager);
        $token = $manager->create($user, 'tests')[1];

        $this->client->request('GET', '/admin/api/product', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseIsSuccessful();
        self::assertSame([], array_filter($this->entries(), static fn (AuditEntry $entry): bool => AuditAction::Login === $entry->getAction()));
    }

    public function testLogIsReservedToSuperAdminsByDefault(): void
    {
        $this->product('Lamp');
        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/audit_log');
        self::assertResponseStatusCodeSame(403);

        $entries = $this->entries('product');
        self::assertCount(1, $entries);
        $this->client->request('GET', '/admin/audit_log/' . $entries[0]->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testNobodyCanWriteInTheLog(): void
    {
        $this->product('Lamp');
        $entries = $this->entries('product');
        self::assertCount(1, $entries);
        $id = (string) $entries[0]->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', '/admin/audit_log/new');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/audit_log/' . $id . '/edit');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/audit_log/' . $id . '/delete');
        self::assertResponseStatusCodeSame(404);

        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(AuditEntry::class, $id));
    }

    public function testDetailShowsTheChangesAndLinksTheItem(): void
    {
        $id = (string) $this->product('Lamp', 100)->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->client->request('GET', '/admin/product/' . $id . '/edit');
        $this->client->submitForm('Save', ['product[price]' => '150']);
        $entries = $this->entries('product');
        self::assertCount(2, $entries);

        $crawler = $this->client->request('GET', '/admin/audit_log/' . $entries[1]->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'Change');
        $row = $crawler->filter('.c-audit-changes tbody tr')->first();
        self::assertSame(['price', '100', '150'], $row->filter('td')->each(static fn ($cell): string => $cell->text()));
        self::assertCount(1, $crawler->filter('a[href="/admin/product/' . $id . '"]'));
    }

    public function testDetailOfADeletedItemHasNoLink(): void
    {
        $product = $this->product('Lamp', 100);
        $id = (string) $product->getId();
        $this->entityManager()->remove($product);
        $this->entityManager()->flush();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $entries = $this->entries('product');
        self::assertCount(2, $entries);
        $crawler = $this->client->request('GET', '/admin/audit_log/' . $entries[1]->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href="/admin/product/' . $id . '"]'));
    }

    public function testListKeepsTheQueryCount(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $this->product('Item ' . $i, $i);
        }
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->client->request('GET', '/admin/audit_log');

        QueryCounter::reset();
        $this->client->request('GET', '/admin/audit_log?page=2&f[action][]=create');

        self::assertResponseIsSuccessful();
        self::assertCount(6, $this->column(0));
        // User refresh + rows + count
        self::assertCount(3, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testActionFilterTakesSeveralActionsAsTags(): void
    {
        $this->product('Desk');
        $id = (string) $this->product('Lamp', 100)->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->client->request('GET', '/admin/product/' . $id . '/edit');
        $this->client->submitForm('Save', ['product[price]' => '150']);

        $crawler = $this->client->request('GET', '/admin/audit_log?f[entityType]=product&f[action][]=create');
        self::assertCount(2, $this->column(0));
        // #[Filter(multiple: true)]: a select of several values, shown as tags, without "any"
        $select = $crawler->filter('select[name="f[action][]"]');
        self::assertNotNull($select->attr('multiple'));
        self::assertSame('', $select->attr('data-core-tags'));
        self::assertCount(0, $select->filter('option[value=""]'));
        self::assertSame(['create'], $select->filter('option[selected]')->each(static fn ($option): string => (string) $option->attr('value')));

        $this->client->request('GET', '/admin/audit_log?f[entityType]=product&f[action][]=create&f[action][]=update');
        self::assertCount(3, $this->column(0));
    }

    public function testPurgeDeletesOnlyTheOldLines(): void
    {
        $this->product('Old');
        $this->entityManager()->createQuery('UPDATE ' . AuditEntry::class . ' entry SET entry.occurredAt = :date')
            ->setParameter('date', new \DateTimeImmutable('-400 days'))
            ->execute();
        $this->product('Recent');

        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException('No kernel'))->find('core:audit:purge'));
        $tester->execute(['--older-than' => '365']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 line(s) deleted.', $tester->getDisplay());
        self::assertSame(['Recent'], array_map(static fn (AuditEntry $entry): mixed => $entry->getChanges()['name']['new'] ?? null, $this->entries('product')));
    }

    /**
     * @return list<AuditEntry> oldest first
     */
    private function entries(?string $type = null): array
    {
        $this->entityManager()->clear();
        $criteria = null === $type ? [] : ['entityType' => $type];

        return array_values($this->entityManager()->getRepository(AuditEntry::class)->findBy($criteria, ['id' => 'ASC']));
    }

    /**
     * @return list<mixed>
     */
    private function rawChanges(): array
    {
        return $this->entityManager()->getConnection()->fetchFirstColumn('SELECT changes FROM core_audit_log');
    }

    private function users(): UserManager
    {
        $users = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $users);

        return $users;
    }
}
