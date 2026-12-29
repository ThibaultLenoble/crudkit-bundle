<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Validator\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\UserLookup;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class UniqueEmailValidator extends ConstraintValidator
{
    public function __construct(
        private readonly UserLookup $lookup,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueEmail) {
            throw new UnexpectedTypeException($constraint, UniqueEmail::class);
        }
        if (!$value instanceof AbstractUser || '' === $value->getEmail()) {
            return;
        }

        $known = $this->lookup->byEmail($value->getEmail());
        if ($known instanceof AbstractUser && !$known->getId()->equals($value->getId())) {
            $this->context->buildViolation($constraint->message)->atPath('email')->addViolation();
        }
    }
}
