# Extending CrudKit

CrudKit has few extension points, each with one job. Pick the first one that fits:

| To change | Use |
|---|---|
| What a resource lists, shows, sorts, filters or allows | its `ResourceDefinition` and the entity attributes ([README](../README.md#a-resource)) |
| How a page looks | a template override, for one resource or for all |
| What happens around a save, a deletion or a lookup | a controller that extends `CrudController` |
| Add something to a page | a slot, a dashboard widget or a menu entry, declared by attribute |
| Add a behaviour | a bulk action, a filter type, a permission or a maker generator, declared by attribute |

Attributes are read when the container is compiled, never on a request. A wrong declaration (an unknown resource, a missing interface, an invalid name) fails at `cache:clear`, not in production.

The services of the core are `final`. Change their output through the points below rather than by replacing them.

## Templates

### All resources

Symfony's bundle override: copy a template of the bundle to `templates/bundles/CrudKitBundle/`, with the same path, and change it. For example, `templates/bundles/CrudKitBundle/crud/index.html.twig` replaces every list.

Prefer extending the original and replacing only a block:

```twig
{# templates/bundles/CrudKitBundle/crud/show.html.twig #}
{% extends '@!CrudKit/crud/show.html.twig' %}

{% block details %}
    {{ parent() }}
    <p class="u-muted">{{ 'product.legal_notice'|trans }}</p>
{% endblock %}
```

### One resource

`->template(Action::Show, 'product/show.html.twig')` in the definition. The template extends the bundle one:

```twig
{% extends '@CrudKit/crud/show.html.twig' %}
{% block page_header %}…{% endblock %}
```

Blocks of the CRUD templates:

| Template | Blocks |
|---|---|
| `crud/index.html.twig` | `title`, `content`, `page_header`, `toolbar`, `filters`, `list_info`, `table`, `table_head`, `row`, `row_actions`, `pagination` |
| `crud/show.html.twig` | `title`, `content`, `page_header`, `details`, `item_actions` |
| `crud/new.html.twig`, `crud/edit.html.twig` | `title`, `content`, `page_header`, `form`, `form_actions` |

The variables are those of the original template: `definition`, `page` (list), `item` (detail and form), `form`.

### Components

The pages are built with Twig components that you can use in your own templates: `<twig:CrudKit:Button>`, `Card`, `Badge`, `Alert`, `Icon`, `PageHeader`, `EmptyState`, `Pagination`, `PerPage`, `SearchForm`, `DeleteButton`, `ConfirmDelete`, `Flashes`. Their parameters are at the top of each file in `templates/components/`.

The colour of an action says what it does, on its text at rest and on its background under the mouse: `danger` deletes or ends the session, `warning` closes or asks for attention, `success` opens or allows, `info` edits or goes to see. `primary` is for the main action of the page, `ghost` to cancel. Use the same name everywhere: `<twig:CrudKit:Button variant="warning">`, `class="c-icon-button c-icon-button--warning"` in a row, `class="c-menu__link c-menu__link--warning"` in a menu. The colours come from the tokens `--core-danger`, `--core-danger-soft`, and so on.

The style follows the brand colour (`crud_kit.brand.color`) and the light, dark or system theme. Your own CSS can use the same custom properties (`--core-primary`, `--core-surface`, `--core-space-4`…). The motion follows `--core-speed` (colours), `--core-speed-move` (what moves) and `--core-ease`.

## Form layout

The fields of a form sit on a 12-column grid. The `width` option of any field sets its share of the line: `full` (default), `two_thirds`, `half`, `third` or `quarter`. On a small screen every field takes the whole line.

`SectionType` groups fields in a card with a title. Its fields edit the object of the form itself, so the entity and the API do not see the sections:

```php
use CrudKit\Bundle\Form\Ui\SectionType;

$builder
    ->add('general', SectionType::class, ['label' => 'resource.product.section.general'])
    ->add('publication', SectionType::class, ['label' => 'resource.product.section.publication', 'column' => 'side']);
$builder->get('general')
    ->add('name', TextType::class)
    ->add('description', TextareaType::class);
$builder->get('publication')
    ->add('active', CheckboxType::class, ['required' => false])
    ->add('category', AutocompleteType::class);
```

As soon as one section has `'column' => 'side'`, the form has two columns: the main one takes 8 of the 12 columns, the side one 4, and each stacks its own sections in the order of the form. Sections without the option go in the main column. Below 64rem the side column comes under the main one. Without any `side` section, the sections share the grid of the form through their `width`.

A choice field with `'multiple' => true` and `'expanded' => false` (a `ChoiceType` or an `EntityType`) is shown as tags: the chosen items, each with a button that removes it, then a search among the others, in a field that looks like the autocomplete. The search ignores accents and case, and finds the items holding every word typed. `'attr' => ['data-placeholder' => '…']` sets the text of the search field, and `'attr' => ['data-core-tags' => false]` keeps the plain select. The select stays the value sent with the form, and works on its own without JavaScript. For many items found on the server, use `AutocompleteType` instead.

## Controller

`->controller(ProductController::class)` serves the pages of the resource with your class. It extends the generic controller and overrides only what it needs:

```php
final class ProductController extends CrudController
{
    protected function save(ResourceDefinition $definition, object $item, bool $isNew): void
    {
        $item->touch();
        parent::save($definition, $item, $isNew);
    }
}
```

Protected methods: `createItem()`, `buildForm()`, `save()`, `remove()`, `saveMany()`, `removeMany()`, `find()`, `findMany()`, `redirectAfterSave()`, `entityManager()`. The access checks (voter, CSRF, POST) stay in the public actions, out of reach of a mistake in an override.

## Large tables

A list costs two queries whatever the number of rows, and filters use the indexes of their columns. Two things grow with the table. Measured on PostgreSQL with 200,000 rows:

- **The search** reads every row, because it ignores case and looks anywhere in the text: about 0.4 s for the whole request. A plain index does not help. With the right one, the query takes less than a millisecond:

```sql
-- #[Searchable], anywhere in the text
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE INDEX product_name_search ON product USING gin (LOWER(name) gin_trgm_ops);
-- #[Searchable(mode: SearchMode::StartsWith)]
CREATE INDEX product_name_start ON product (LOWER(name) text_pattern_ops);
```

  PostgreSQL only uses them when every searched field belongs to the table of the resource. Searching a field of an association too (`#[Searchable(path: 'name')]`) reads all the rows again: filter by the association instead.
- **The last pages** sort everything that comes before them: about 0.3 s for page 4,000. Let people filter rather than turn pages.

Add these indexes in a migration, once a table passes some tens of thousands of rows.

## Access rights

Each action of a resource has a voter attribute, `core.resource.<action>` (`index`, `show`, `new`, `edit`, `delete`). It is granted to the role of the action (`->role()`, else the role of the resource), then to the roles chosen on the role screen of the back-office.

Your own rights are declared where they are checked, and are given to roles on the same screen:

```php
#[AsPermission('report.export', label: 'Export the reports', group: 'Reports', roles: ['ROLE_ADMIN'])]
final class ReportController extends AbstractController
{
    #[Route('/admin/reports/export', name: 'app_report_export', methods: ['POST'])]
    #[IsGranted('report.export')]
    public function export(): Response { … }
}
```

Without `roles`, only `ROLE_SUPER_ADMIN` has the permission, until a role is given it.

### Items that belong to someone

Put `#[Owner]` on the association to the user, and everyone only has their own items:

```php
#[Owner]
#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false)]
private ?User $owner = null;
```

- The core sets the owner when the item is created, in the back-office and the API. Leave the property out of the form.
- The lists, their search, filters and counts, the pages, the bulk actions, the dashboard tiles, the autocompletion and the choices of an `EntityType` only hold the items of the user. The item of someone else answers 404, like one that does not exist.
- Roles do not change that: a super admin sees their own items only.
- With the [vault](vault.md), the people someone lets read their data see the items too, and cannot change them. `->listField('owner')` tells them apart.
- The activity log says who changed which item and when, without its name nor any value.

The rule covers the entity of each resource, and those its filters and autocompletions search in. Three cases are yours:

- **Your own queries** (a report, an export, a dashboard widget that uses the repository): inject `ItemOwnership` and call `restrict($queryBuilder, 'alias', Document::class)`, or `canRead($item)` and `canChange($item)`. Without a user, in a command or a Messenger handler, `restrict()` keeps nothing.
- **An impersonation** shows the items of the account, though not those its user was allowed to read. Ask for the consent of the user (below), and seal what must stay unreadable.
- **A table that already has rows** needs an owner for each before the column refuses `NULL`.

This is a rule of the application: whoever reads the database still reads what is not sealed. Use the vault for that.

## Impersonation

```yaml
crud_kit:
    impersonation:
        enabled: true
        redirect_path: /        # page opened as the user, the back-office by default
```

Whoever holds `core.user.impersonate` (super admins, until a role is given it) gets a button on the page of a user. A banner stays on every page of the back-office, with the way back. Include `@CrudKit/layout/_impersonation.html.twig` in your own layout to show it on your pages too. Add the `access_control` rule of the README, so that an account without access to the back-office can still be left.

The core always refuses a disabled account, someone who manages security, and a user with a role the impersonator lacks. It checks this again on each request. The password, the two-factor authentication, the tokens and the sessions of the account are out of reach, and the activity log keeps both names.

To ask for the consent of the user, replace the policy. It has the last word, but cannot allow what the core refuses:

```php
#[AsAlias(ImpersonationPolicyInterface::class)]
final class ConsentPolicy implements ImpersonationPolicyInterface
{
    public function __construct(private readonly SupportCodes $codes)
    {
    }

    public function needsCode(): bool
    {
        return true;   // shows the field in the back-office
    }

    public function allows(AbstractUser $actor, AbstractUser $target, #[\SensitiveParameter] string $code): bool
    {
        // Your service: a random code the user creates from their account, stored hashed, valid a few minutes, forgotten once used
        return $this->codes->consume($target, $code);
    }
}
```

A voter would not do: with the default strategy of Symfony, one voter is enough to grant, so another one cannot refuse.

## Vault

With `#[Owner]` (above), the people someone lets read their sealed data also see their items. Without it, ask `VaultManager::canRead($reader, $owner)` in your voter: see [Vault](vault.md).

## Menu

Resources appear in the menu through `->menu(group, order, icon)`. Another page gets an entry with an attribute on its action:

```php
#[Route('/admin/reports', name: 'app_reports')]
#[AsMenuItem(label: 'menu.reports', group: 'analytics', icon: 'list', permission: 'report.view')]
public function index(): Response
```

Entries computed at runtime (from the database, for example) come from a service implementing `MenuProviderInterface`.

## Slots

A slot is a named place in a page where the application adds HTML. The service decides, per page, whether it shows something:

```php
#[AsSlotContent('crud.index.toolbar', template: 'product/_export_button.html.twig')]
final class ExportButton implements SlotContentInterface
{
    public function context(string $slot, array $context): ?array
    {
        // Variables of the template, or null to show nothing here
        return 'product' === $context['definition']->getName() ? ['label' => 'Export'] : null;
    }
}
```

Slots: `layout.head`, `layout.sidebar.bottom`, `login.form.bottom`, `dashboard.top`, `dashboard.tiles`, `crud.index.toolbar`, `crud.index.actions`, `crud.form.after`, `crud.show.after`, `account.cards`.

## Dashboard

The home page shows the widgets, then a shortcut per menu entry. A widget is a bento tile:

```php
#[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 10)]
final class ActiveProducts implements DashboardWidgetInterface
{
    public function __construct(private readonly DashboardData $data) {}

    public function context(): ?array
    {
        return $this->data->stat('product', new TranslatableMessage('dashboard.active_products'), ['active' => '1']);
    }
}
```

- `DashboardData::stat(resource, label, filters)`: a count, linked to the filtered list. Use it with `@CrudKit/dashboard/stat.html.twig`.
- `DashboardData::latest(resource, label, limit, sort:, direction:, filters:, title:, detail:)`: the first items of the list, each linked to its page. Use it with `@CrudKit/dashboard/latest.html.twig`.

Both go through the list of the resource: its columns, its whitelisted filters (by filter key, the `f[...]` of the list URL) and its voter. A user who may not list the resource does not see the tile. Each tile costs one query.

Options of the attribute: `order` (smallest first), `wide` (two columns), `permission` (a role or voter attribute). Your own template receives the variables of `context()`, and nothing else.

To keep only the widgets and the slots, without the shortcuts to the menu entries (the menu itself does not change):

```yaml
crud_kit:
    dashboard:
        menu_tiles: false
```

## Bulk actions

The checkboxes of a list run deletion (with the delete action) and the edit of the properties named by `->bulkEdit(...)`. Add your own:

```php
#[AsBulkAction(resource: 'product', name: 'feature', label: 'bulk.feature', requires: Action::Edit)]
final class FeatureProducts implements BulkActionInterface
{
    public function execute(ResourceDefinition $definition, array $items): void
    {
        foreach ($items as $product) {
            $product->setFeatured(true);
        }
        // Saved by the controller, in one flush
    }
}
```

The voter of `requires` is checked on every item before `execute()`.

A resource with `->api()` offers the same actions through `POST /{resource}/bulk`: see [Without the back-office](headless.md#bulk-actions).

## Filter types

The types `text`, `choice`, `boolean`, `number_range`, `date_range` and `entity` cover the usual columns, and `#[Filter]` picks one from the Doctrine type. A new type implements `FilterTypeInterface`: it normalizes the raw value, adds its condition to the query with a parameter, renders its control and describes itself in the OpenAPI document. It is declared with `#[AsFilterType('my_type')]`, then used as `#[Filter(type: 'my_type')]`. Its template receives `multiple` (from `#[Filter(multiple: true)]`) along with the other variables.

## Activity log

Resources are logged unless declared `->audit(false)`. So are users, roles, permissions and API tokens. Mark the properties that must never be logged with `#[Sensitive]`: the change is recorded, the value is not. The same goes for `#[Encrypted]` ones. During an impersonation, the author is the real person and `actingAs` the account they were using.

## Maker

`make:core:resource` writes its files through generators. Add one (a voter, a fixture…) with a service implementing `ResourceFileGeneratorInterface`: it is picked up automatically, and `--skip=<name>` leaves it out.

## Translations

Labels of the resources are in the `resources` domain: `resource.<name>.label`, `resource.<name>.field.<field>` (a dot becomes `_`: `category.name` is `category_name`), `resource.<name>.section.<section>`. The maker writes them in English and French. The texts of the core are in the `CrudKit` domain, and can be overridden by a file `translations/CrudKit.<locale>.yaml` of the application.
