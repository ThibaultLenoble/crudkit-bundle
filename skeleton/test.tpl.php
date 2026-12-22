<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $v['namespace'] ?>\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use <?= $v['userClass'] ?>;

/**
 * Access rules of the "<?= $v['name'] ?>" resource: refused ones first, then the allowed ones.
 */
final class <?= $v['class'] ?>ResourceTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAnonymousVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', $this->url('index'));

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUserWithoutTheRoleIsRefused(): void
    {
        $this->logIn(['ROLE_USER']);

        $this->client->request('GET', $this->url('index'));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $this->url('new'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminSeesTheList(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('GET', $this->url('index'));

        self::assertResponseIsSuccessful();
    }

    public function testFormWithoutCsrfTokenIsRefused(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('POST', $this->url('new'), ['<?= $v['formName'] ?>' => ['_token' => 'forged']]);

        self::assertResponseStatusCodeSame(422);
    }
<?php if ($v['creatable']) { ?>

    public function testAdminCreatesAnItem(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', $this->url('new'));

        $this->client->submitForm('Save', [
<?php foreach ($v['sample'] as $field => $value) { ?>
            '<?= $v['formName'] ?>[<?= $field ?>]' => '<?= $value ?>',
<?php } ?>
        ]);

        self::assertResponseStatusCodeSame(303);
    }
<?php } ?>

    /**
     * @param list<string> $roles
     */
    private function logIn(array $roles): void
    {
        $user = new <?= $v['userShortClass'] ?>()->setEmail(bin2hex(random_bytes(6)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist($user);
        $entityManager->flush();

        $this->client->loginUser($user);
    }

    private function url(string $action): string
    {
        return self::getContainer()->get('router')->generate('core_<?= $v['name'] ?>_' . $action);
    }
}
