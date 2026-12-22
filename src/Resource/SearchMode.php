<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

/**
 * How the search box matches a field, always case-insensitive.
 */
enum SearchMode: string
{
    /** "lamp" finds "Desk lamp" */
    case Contains = 'contains';
    /** "lam" finds "Lamp shade", not "Desk lamp": can use an index */
    case StartsWith = 'starts_with';
    /** The whole value: references, e-mail addresses */
    case Exact = 'exact';
}
