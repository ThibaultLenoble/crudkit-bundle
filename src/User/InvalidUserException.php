<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\User;

use Symfony\Component\Validator\ConstraintViolationListInterface;

final class InvalidUserException extends \InvalidArgumentException
{
    public function __construct(
        public readonly ConstraintViolationListInterface $violations,
    ) {
        $messages = [];
        foreach ($violations as $violation) {
            $path = $violation->getPropertyPath();
            $messages[] = ('' === $path ? '' : $path . ': ') . $violation->getMessage();
        }

        parent::__construct(implode("\n", $messages));
    }
}
