<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Security;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use CrudKit\Bundle\Tests\App\Entity\Category;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The refusals of the resource voter that no route reaches: even a super admin is refused.
 */
final class ResourceVoterTest extends KernelTestCase
{
    use TestHelpers;

    protected function setUp(): void
    {
        self::bootKernel();
        $user = $this->account(['ROLE_SUPER_ADMIN']);
        $tokenStorage = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'admin', $user->getRoles()));
    }

    public function testSuperAdminMayUseAnActionOfTheResource(): void
    {
        self::assertTrue($this->granted('core.resource.show', new ResourceSubject($this->definition('category'), new Category('Garden'))));
    }

    public function testAnActionTheResourceDoesNotHaveIsRefused(): void
    {
        // The category resource has only index and show
        self::assertFalse($this->granted('core.resource.edit', new ResourceSubject($this->definition('category'), new Category('Garden'))));
        self::assertFalse($this->granted('core.resource.unknown', new ResourceSubject($this->definition('category'))));
    }

    public function testAnItemActionWithoutItemOrTheReverseIsRefused(): void
    {
        self::assertFalse($this->granted('core.resource.show', new ResourceSubject($this->definition('category'))));
        self::assertFalse($this->granted('core.resource.index', new ResourceSubject($this->definition('category'), new Category('Garden'))));
    }

    public function testAnItemOfAnotherClassIsRefused(): void
    {
        self::assertFalse($this->granted('core.resource.show', new ResourceSubject($this->definition('category'), new Product())));
    }

    private function granted(string $attribute, ResourceSubject $subject): bool
    {
        $checker = self::getContainer()->get('security.authorization_checker');
        self::assertInstanceOf(AuthorizationCheckerInterface::class, $checker);

        return $checker->isGranted($attribute, $subject);
    }

    private function definition(string $name): ResourceDefinition
    {
        $registry = self::getContainer()->get(ResourceRegistry::class);
        self::assertInstanceOf(ResourceRegistry::class, $registry);

        return $registry->get($name);
    }
}
