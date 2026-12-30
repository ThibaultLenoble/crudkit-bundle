<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Tests\App\Entity\Note;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class VaultPagesTest extends WebTestCase
{
    use TestHelpers;

    public function testPagesShowSealedValuesToTheBrowserOnly(): void
    {
        $client = $this->client();
        $admin = $this->account(['ROLE_ADMIN', 'ROLE_NOTES']);
        $author = $this->account([]);
        $value = 's1.' . $author->getId() . '.' . Uuid::v4() . '.' . str_repeat('A', 16) . '.' . str_repeat('B', 40);
        $note = new Note();
        $note->setTitle('Private');
        $note->setContent($value);
        $this->entityManager()->persist($note);
        $this->entityManager()->flush();
        $client->loginUser($admin);

        foreach (['/admin/note', '/admin/note/' . $note->getId()] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('[data-core-sealed="' . $value . '"]', 'Encrypted');
            self::assertSelectorExists('[data-core-vault][data-user="' . $admin->getId() . '"]');
        }

        // The field a person types in is never sent: it has no name
        $crawler = $client->request('GET', '/admin/note/' . $note->getId() . '/edit');
        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('[data-core-sealed-input]')->attr('name'));
        self::assertSelectorExists('[data-core-sealed-input][disabled][data-readonly]');
        $client->submit($crawler->filter('form[name=note]')->form(['note[title]' => 'Renamed']));
        self::assertResponseRedirects();
        $client->request('GET', '/admin/note/' . $note->getId() . '/edit');
        $client->submit($client->getCrawler()->filter('form[name=note]')->form(['note[content]' => '']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.c-field__errors', 'Only its author');
    }

    public function testCallsNeedTheCsrfToken(): void
    {
        $client = $this->client();
        $client->loginUser($this->account(['ROLE_ADMIN']));
        $client->request('GET', '/admin/account/vault');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-core-vault-form="create"]');
        $token = $client->getCrawler()->filter('[data-core-vault]')->attr('data-token');

        $client->request('POST', '/admin/account/vault/reset', server: ['CONTENT_TYPE' => 'application/json'], content: '{"confirm":true}');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/account/vault/reset', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: '{"confirm":true}');
        // Past the token: no vault yet
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheMenuOffersToLockTheVaultAndToLogOut(): void
    {
        $client = $this->client();
        $client->loginUser($this->account(['ROLE_ADMIN']));

        $client->request('GET', '/admin/');

        // Hidden until vault.js finds the vault unlocked
        self::assertSelectorTextSame('#core-account button.c-menu__link--warning[data-core-vault-lock][hidden]', 'Lock my vault');
        self::assertSelectorTextSame('#core-account a.c-menu__link--danger[href*="/logout"]', 'Log out');
    }

    public function testNothingExistsUnlessEnabled(): void
    {
        $client = $this->client('test_no_menu_tiles');
        $client->loginUser($this->account(['ROLE_ADMIN']));

        foreach (['', '/state'] as $path) {
            $client->request('GET', '/admin/account/vault' . $path);
            self::assertResponseStatusCodeSame(404);
        }
        $client->request('GET', '/admin/account');
        self::assertSelectorNotExists('[data-core-vault], #vault');
        self::assertSelectorNotExists('[data-core-vault-lock]');
    }

    private function client(string $environment = 'test'): KernelBrowser
    {
        $client = self::createClient(['environment' => $environment]);
        $client->disableReboot();

        return $client;
    }
}
