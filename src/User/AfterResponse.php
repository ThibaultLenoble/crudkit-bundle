<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Work done once the answer left: neither its duration nor its failure tells the visitor whether
 * an address has an account. At once outside a request (console).
 */
final class AfterResponse implements ResetInterface
{
    /** @var list<\Closure(): void> */
    private array $tasks = [];

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @param \Closure(): void $task
     */
    public function run(\Closure $task): void
    {
        if ($this->requestStack->getMainRequest() instanceof Request) {
            $this->tasks[] = $task;
        } else {
            $task();
        }
    }

    #[AsEventListener]
    public function onTerminate(TerminateEvent $event): void
    {
        while (null !== $task = array_shift($this->tasks)) {
            $task();
        }
    }

    public function reset(): void
    {
        $this->tasks = [];
    }
}
