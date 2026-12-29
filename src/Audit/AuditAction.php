<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Audit;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What an entry of the activity log records.
 */
enum AuditAction: string implements TranslatableInterface
{
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    case Login = 'login';
    case LoginFailure = 'login_failure';
    case Impersonate = 'impersonate';
    case ImpersonateEnd = 'impersonate_end';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('core.audit.action.' . $this->value, [], 'CrudKit', $locale);
    }
}
