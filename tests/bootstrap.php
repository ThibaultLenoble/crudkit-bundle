<?php

declare(strict_types=1);

use CrudKit\Bundle\Tests\App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require __DIR__ . '/../vendor/autoload.php';

// Fresh schema of the test database once per run; each test then runs in a rolled back
// transaction (dama/doctrine-test-bundle)
$kernel = new Kernel('test', true);
$kernel->boot();
$entityManager = $kernel->getContainer()->get('doctrine.orm.entity_manager');
if (!$entityManager instanceof EntityManagerInterface) {
    throw new LogicException('No Doctrine entity manager in the tests kernel.');
}

$schemaTool = new SchemaTool($entityManager);
$metadata = $entityManager->getMetadataFactory()->getAllMetadata();
$schemaTool->dropDatabase();
$schemaTool->createSchema($metadata);
$kernel->shutdown();
