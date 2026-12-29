<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;
use CrudKit\Bundle\Tests\App\Entity\Document;
use CrudKit\Bundle\Tests\App\Entity\Folder;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Items with an #[Owner] in the back-office. The API: ApiOwnershipTest.
 */
final class OwnershipTest extends WebTestCase
{
    use TestHelpers;

    private KernelBrowser $client;
    private User $ada;
    private Document $secret;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->ada = $this->account(['ROLE_ADMIN', 'ROLE_NOTES']);
        $folder = new Folder()->setOwner($this->ada)->setTitle('Folder of Ada');
        $this->secret = new Document()->setOwner($this->ada)->setTitle('Diary of Ada')->setFolder($folder);
        $this->entityManager()->persist($folder);
        $this->entityManager()->persist($this->secret);
        $this->entityManager()->flush();
    }

    public function testSuperAdminSeesNothingOfTheItems(): void
    {
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));
        $url = '/admin/document/' . $this->secret->getId();

        foreach (['/admin/document', '/admin/document/new', '/admin/autocomplete/document/folder', '/admin/audit_log'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString('of Ada', (string) $this->client->getResponse()->getContent());
        }
        foreach ([['GET', $url], ['GET', $url . '/edit'], ['POST', $url . '/delete']] as [$method, $path]) {
            $this->client->request($method, $path);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testOwnerCreatesAndEditsTheirItems(): void
    {
        $this->client->loginUser($this->ada);
        $this->client->request('GET', '/admin/document/new');
        self::assertResponseIsSuccessful();
        $form = $this->client->getCrawler()->filter('form[name=document]')->form(['document[title]' => 'Another of Ada']);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', '/admin/document');
        self::assertCount(2, $crawler->filter('tbody a.c-table__main'));
        self::assertCount(2, $crawler->filter('tbody a[href$="/edit"]'));
    }

    public function testReaderIsNotOfferedWhatTheyMayNotDo(): void
    {
        $bob = $this->account(['ROLE_ADMIN', 'ROLE_NOTES']);
        $this->entityManager()->persist(new VaultReader($this->ada, $bob, 'proof'));
        $own = new Document()->setOwner($bob)->setTitle('Diary of Bob');
        $this->entityManager()->persist($own);
        $this->entityManager()->flush();
        $this->client->loginUser($bob);

        $crawler = $this->client->request('GET', '/admin/document');
        self::assertCount(2, $crawler->filter('tbody a.c-table__main'));
        self::assertSame(['/admin/document/' . $own->getId() . '/edit'], $crawler->filter('tbody a[href$="/edit"]')->extract(['href']));

        $crawler = $this->client->request('GET', '/admin/document/' . $this->secret->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href$="/edit"]'));
        $this->client->request('GET', '/admin/document/' . $this->secret->getId() . '/edit');
        self::assertResponseStatusCodeSame(403);
    }

    public function testWithoutAUserNothingIsCounted(): void
    {
        $lister = self::getContainer()->get(ResourceLister::class);
        self::assertInstanceOf(ResourceLister::class, $lister);
        $registry = self::getContainer()->get(ResourceRegistry::class);
        self::assertInstanceOf(ResourceRegistry::class, $registry);

        self::assertSame(0, $lister->total($registry->get('document'), new ListQuery()));
    }

    public function testLimitCostsOneQueryWhateverTheNumberOfItems(): void
    {
        $this->client->loginUser($this->ada);
        $counts = [];
        foreach ([1, 20] as $more) {
            for ($i = 0; $i < $more; ++$i) {
                $this->entityManager()->persist(new Document()->setOwner($this->entityManager()->getReference(User::class, $this->ada->getId()) ?? $this->ada)->setTitle('Page ' . $i));
            }
            $this->entityManager()->flush();
            $this->entityManager()->clear();
            QueryCounter::$queries = [];
            $this->client->request('GET', '/admin/document');
            $counts[] = \count(QueryCounter::$queries);
        }

        self::assertSame($counts[0], $counts[1]);
        self::assertCount(1, array_filter(QueryCounter::$queries, static fn (string $sql): bool => str_contains($sql, 'core_vault_reader')));
    }
}
