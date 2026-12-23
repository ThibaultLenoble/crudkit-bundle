<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Access;

use CrudKit\Bundle\Access\RoleHierarchy;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Tests\App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Cache\CacheInterface;

final class RoleHierarchyTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $this->clearCache();
    }

    protected function tearDown(): void
    {
        $this->clearCache();
        parent::tearDown();
    }

    public function testReachableRolesFollowAChangeMadeInTheSameRequest(): void
    {
        // Someone must still manage security after each change
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist(new User()->setEmail('boss@example.com')->setRoles(['ROLE_SUPER_ADMIN'])->setPassword('not-used'));
        $entityManager->flush();

        $role = new Role()->setCode('ROLE_SALES')->setLabel('Sales');
        $this->manager()->saveRole($role);
        self::assertSame(['ROLE_SALES'], $this->hierarchy()->getReachableRoleNames(['ROLE_SALES']));

        // Remembered between two votes, recomputed once the model changed
        $role->setParents(['ROLE_EDITOR']);
        $this->manager()->saveRole($role);

        self::assertSame(['ROLE_SALES', 'ROLE_EDITOR'], $this->hierarchy()->getReachableRoleNames(['ROLE_SALES']));
    }

    private function hierarchy(): RoleHierarchy
    {
        $hierarchy = self::getContainer()->get('security.role_hierarchy');
        self::assertInstanceOf(RoleHierarchy::class, $hierarchy);

        return $hierarchy;
    }

    private function manager(): SecurityManager
    {
        $manager = self::getContainer()->get(SecurityManager::class);
        self::assertInstanceOf(SecurityManager::class, $manager);

        return $manager;
    }

    private function clearCache(): void
    {
        $cache = self::getContainer()->get(SecurityModel::CACHE_POOL);
        self::assertInstanceOf(CacheInterface::class, $cache);
        $cache->delete('model');
    }
}
