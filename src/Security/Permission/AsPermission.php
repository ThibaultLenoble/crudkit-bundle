<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Permission;

/**
 * Declares a permission of the application, given to roles in the back-office (role screen)
 * and checked like any other: is_granted('report.export'), #[IsGranted('report.export')],
 * #[AsMenuItem(permission: 'report.export')]. Put it on the class or method that checks it:
 *
 *     #[AsPermission('report.export', label: 'Export the reports', group: 'Reports')]
 *     final class ReportController extends AbstractController
 *
 * $roles apply until roles are chosen in the back-office. With none, only ROLE_SUPER_ADMIN
 * has it: deny by default. Read when the container is compiled.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class AsPermission
{
    /**
     * @param list<string> $roles
     */
    public function __construct(
        public string $name,
        public ?string $label = null,
        public string $group = 'application',
        public array $roles = [],
        public string $translationDomain = 'resources',
    ) {
    }
}
