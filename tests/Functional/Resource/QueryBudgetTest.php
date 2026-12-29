<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;
use CrudKit\Bundle\Tests\App\Entity\Document;
use CrudKit\Bundle\Tests\App\Entity\Folder;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Most SQL queries a page may send, the user or token included, however many rows there are.
 */
final class QueryBudgetTest extends WebTestCase
{
    use TestHelpers;

    #[TestWith(['test', '/admin/', 4])]
    #[TestWith(['test', '/admin/document?page=2', 5])]
    #[TestWith(['test', '/admin/document/new', 4])]
    #[TestWith(['test', '/admin/security/users?page=2', 3])]
    #[TestWith(['test', '/admin/security/roles', 3])]
    #[TestWith(['test', '/admin/audit_log', 3])]
    #[TestWith(['test', '/admin/account', 3])]
    #[TestWith(['test_headless', '/api/document?page=2', 5])]
    #[TestWith(['test_headless', '/api/document?q=page', 5])]
    #[TestWith(['test_headless', '/api/autocomplete/document/folder?q=folder', 4])]
    #[TestWith(['test_headless', '/api/security/users?page=2', 4])]
    #[TestWith(['test_headless', '/api/security/roles', 3])]
    #[TestWith(['test_headless', '/api/audit_log', 4])]
    #[TestWith(['test_headless', '/api/account', 2])]
    #[TestWith(['test_headless', '/api/openapi.json', 3])]
    public function testPageStaysWithinItsQueries(string $environment, string $url, int $most): void
    {
        $client = self::createClient(['environment' => $environment]);
        $client->disableReboot();
        $user = $this->account(['ROLE_SUPER_ADMIN']);
        for ($i = 0; $i < 30; ++$i) {
            $other = $this->account(['ROLE_NOTES']);
            $folder = new Folder()->setOwner($user)->setTitle('Folder ' . $i);
            $this->entityManager()->persist($folder);
            $this->entityManager()->persist(new Document()->setOwner($user)->setTitle('Page ' . $i)->setFolder($folder));
            $this->entityManager()->persist(new VaultReader($other, $user, 'proof'));
        }
        $this->entityManager()->flush();
        self::assertNotSame(0, $this->entityManager()->getRepository(AuditEntry::class)->count(['action' => AuditAction::Create]));

        $server = [];
        if ('test_headless' === $environment) {
            $tokens = self::getContainer()->get(ApiTokenManager::class);
            self::assertInstanceOf(ApiTokenManager::class, $tokens);
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $tokens->create($user, 'Tests')[1];
        } else {
            $client->loginUser($user);
        }
        // The first request fills the cache of the roles
        $client->request('GET', $url, server: $server);
        $this->entityManager()->clear();
        QueryCounter::reset();
        $client->request('GET', $url, server: $server);

        self::assertResponseIsSuccessful();
        self::assertLessThanOrEqual($most, \count(QueryCounter::$queries), implode("\n", QueryCounter::$queries));
    }
}
