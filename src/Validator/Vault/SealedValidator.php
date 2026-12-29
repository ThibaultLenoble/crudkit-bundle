<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Validator\Vault;

use CrudKit\Bundle\Vault\SealedValue;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class SealedValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Sealed) {
            throw new UnexpectedTypeException($constraint, Sealed::class);
        }
        if (null !== $value && '' !== $value && !SealedValue::parse($value) instanceof SealedValue) {
            $this->context->buildViolation($constraint->message)->setTranslationDomain('CrudKit')->addViolation();
        }
    }
}
