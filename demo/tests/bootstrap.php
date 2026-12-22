<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');

// Fresh test database built from the migrations, so the tests also prove they run
$kernel = new Kernel('test', true);
$kernel->boot();
$application = new Application($kernel);
$application->setAutoExit(false);
$output = new ConsoleOutput(ConsoleOutput::VERBOSITY_QUIET);
foreach ([
    ['command' => 'doctrine:database:drop', '--force' => true, '--if-exists' => true],
    ['command' => 'doctrine:database:create'],
    ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true],
] as $command) {
    if (0 !== $application->run(new ArrayInput($command), $output)) {
        throw new RuntimeException(sprintf('"%s" failed.', $command['command']));
    }
}
$kernel->shutdown();
