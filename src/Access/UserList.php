<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Access;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourcePage;
use CrudKit\Bundle\Resource\SearchMode;
use CrudKit\Bundle\User\EmailIndex;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The list of the accounts, for the back-office and the API. With encrypted addresses it is in
 * order of creation, and the search needs the whole address.
 */
final class UserList
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly ResourceLister $lister,
        private readonly EmailIndex $index,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    public function page(ListQuery $query): ResourcePage
    {
        $definition = ResourceDefinition::create('user', $this->userClass)
            ->listField('email', sortable: !$this->index->isEnabled())
            ->listField('roles')
            ->listField('enabled', sortable: true);
        if (!$this->index->isEnabled()) {
            return $this->lister->list($definition->search('email')->sortBy('email'), $query);
        }

        $search = '' !== $query->search ? $this->index->of($query->search) : '';
        $page = $this->lister->list(
            $definition->searchField('emailIndex', SearchMode::Exact),
            new ListQuery($query->page, $query->sort, $query->direction, $search, $query->filters, $query->perPage),
        );

        // The page shows what was typed, not its index
        return new ResourcePage($page->rows, $page->total, $page->page, $page->perPage, $page->sort, $page->direction, $query->search, $page->filters, $page->filterQuery, $page->chosenPerPage);
    }
}
