<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

enum Action: string
{
    case Index = 'index';
    case Show = 'show';
    case New = 'new';
    case Edit = 'edit';
    case Delete = 'delete';

    /**
     * Security attribute checked by the voters, e.g. "core.resource.edit".
     */
    public function attribute(): string
    {
        return 'core.resource.' . $this->value;
    }

    public function needsSubject(): bool
    {
        return match ($this) {
            self::Index, self::New => false,
            self::Show, self::Edit, self::Delete => true,
        };
    }
}
