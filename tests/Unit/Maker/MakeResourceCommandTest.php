<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Maker;

use CrudKit\Bundle\Form\Resource\AutocompleteType;
use CrudKit\Bundle\Maker\Generator\DefinitionGenerator;
use CrudKit\Bundle\Maker\Generator\EntityGenerator;
use CrudKit\Bundle\Maker\Generator\FormGenerator;
use CrudKit\Bundle\Maker\Generator\TestGenerator;
use CrudKit\Bundle\Maker\Generator\TranslationGenerator;
use CrudKit\Bundle\Maker\MakeResourceCommand;
use CrudKit\Bundle\Maker\SkeletonRenderer;
use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class MakeResourceCommandTest extends TestCase
{
    private const array PRODUCT = [
        'class' => 'Product',
        '--field' => ['name:string:120', 'description:text?', 'price:decimal', 'stock:integer', 'active:boolean', 'releasedAt:date?', 'category:relation:Category.name'],
        '--sortable' => 'name,price',
        '--search' => 'name',
        '--filter' => 'price,active,category',
        '--api' => true,
    ];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/core-maker-' . bin2hex(random_bytes(6));
        new Filesystem()->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    public function testItWritesEveryFileOfTheResource(): void
    {
        $tester = $this->make(self::PRODUCT);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        foreach (['src/Entity/Product.php', 'src/Form/ProductType.php', 'src/Resource/ProductResource.php', 'tests/Functional/ProductResourceTest.php'] as $path) {
            self::assertFileExists($this->dir . '/' . $path);
            // Throws a ParseError when the generated code is not valid PHP
            token_get_all($this->read($path), \TOKEN_PARSE);
        }
        self::assertFileExists($this->dir . '/translations/resources.en.yaml');
        self::assertFileExists($this->dir . '/translations/resources.fr.yaml');
    }

    public function testEntityIndexesSortedAndSearchedColumns(): void
    {
        $this->make(self::PRODUCT);
        $entity = $this->read('src/Entity/Product.php');

        self::assertStringContainsString("#[ORM\\Index(fields: ['name'])]", $entity);
        self::assertStringContainsString("#[ORM\\Index(fields: ['price'])]", $entity);
        self::assertStringNotContainsString("#[ORM\\Index(fields: ['stock'])]", $entity);
        self::assertStringContainsString('private Uuid $id;', $entity);
        self::assertStringContainsString('#[Assert\\Length(max: 120)]', $entity);
        self::assertStringContainsString('#[ORM\\JoinColumn(nullable: false)]', $entity);
    }

    public function testFormIsAnExplicitWhitelist(): void
    {
        $this->make(self::PRODUCT);
        $form = $this->read('src/Form/ProductType.php');

        self::assertStringContainsString("->add('name', TextType::class, ['empty_data' => ''])", $form);
        // Short fields share a line on wide screens
        self::assertStringContainsString("->add('category', AutocompleteType::class, ['width' => 'half'])", $form);
        self::assertStringContainsString('use ' . AutocompleteType::class . ';', $form);
        self::assertStringNotContainsString("'id'", $form);
    }

    public function testSortAndSearchAreAttributesOfTheEntity(): void
    {
        $this->make(self::PRODUCT);
        $entity = $this->read('src/Entity/Product.php');

        self::assertMatchesRegularExpression("/#\\[Sortable\\(default: 'asc'\\)\\]\\s+#\\[Searchable\\]\\s+private string \\\$name/", $entity);
        self::assertMatchesRegularExpression('/#\\[Sortable\\]\\s+#\\[Filter\\]\\s+private \\?string \\$price/', $entity);
        self::assertStringContainsString('use ' . Sortable::class . ';', $entity);
        self::assertStringContainsString("#[ORM\\Index(fields: ['price'])]", $entity);
    }

    public function testFiltersAreAttributesOfTheEntity(): void
    {
        $this->make(self::PRODUCT);
        $entity = $this->read('src/Entity/Product.php');

        self::assertMatchesRegularExpression('/#\\[Filter\\]\\s+private bool \\$active/', $entity);
        self::assertMatchesRegularExpression('/#\\[Filter\\(path: \'name\'\\)\\]\\s+private \\?Category \\$category/', $entity);
        self::assertStringContainsString("#[ORM\\Index(fields: ['active'])]", $entity);
        // The column of a relation is indexed by Doctrine
        self::assertStringNotContainsString("#[ORM\\Index(fields: ['category'])]", $entity);
    }

    public function testRelationWithoutFilterIsStillSearchableInItsForm(): void
    {
        $this->make(['class' => 'Note', '--field' => ['title:string', 'category:relation:Category.name?']]);
        $entity = $this->read('src/Entity/Note.php');

        self::assertMatchesRegularExpression('/#\\[Autocomplete\\(label: \'name\'\\)\\]\\s+private \\?Category \\$category/', $entity);
        self::assertStringNotContainsString('use ' . Filter::class . ';', $entity);
    }

    public function testDefinitionListsTheFieldsAndExposesTheApi(): void
    {
        $this->make(self::PRODUCT);
        $definition = $this->read('src/Resource/ProductResource.php');

        self::assertStringContainsString("ResourceDefinition::create('product', Product::class)", $definition);
        self::assertStringContainsString("->listField('name')", $definition);
        self::assertStringContainsString("->listField('category.name')", $definition);
        // Long texts are left out of lists, kept in the detail
        self::assertStringNotContainsString("->listField('description')", $definition);
        self::assertStringContainsString("->showField('description')", $definition);
        self::assertStringNotContainsString('->search(', $definition);
        self::assertStringContainsString('->api()', $definition);
    }

    public function testGeneratedTestChecksRefusedAccessFirst(): void
    {
        $this->make(self::PRODUCT);
        $test = $this->read('tests/Functional/ProductResourceTest.php');

        self::assertStringContainsString('testUserWithoutTheRoleIsRefused', $test);
        self::assertStringContainsString('testFormWithoutCsrfTokenIsRefused', $test);
        // A required relation needs existing data: no generic creation test
        self::assertStringNotContainsString('testAdminCreatesAnItem', $test);
    }

    public function testExistingFilesAreNeverOverwritten(): void
    {
        new Filesystem()->dumpFile($this->dir . '/src/Form/ProductType.php', 'mine');

        $tester = $this->make(self::PRODUCT);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame('mine', $this->read('src/Form/ProductType.php'));
        // All or nothing: the other files are not written either
        self::assertFileDoesNotExist($this->dir . '/src/Entity/Product.php');
    }

    public function testTranslatedLabelsAreKept(): void
    {
        new Filesystem()->dumpFile($this->dir . '/translations/resources.fr.yaml', "resource:\n    product:\n        label: Produit\n    other:\n        label: Autre\n");

        $this->make(self::PRODUCT);
        $fr = $this->read('translations/resources.fr.yaml');

        self::assertStringContainsString('label: Produit', $fr);
        self::assertStringContainsString('label: Autre', $fr);
        self::assertStringContainsString('category_name: Category', $fr);
    }

    public function testGeneratorCanBeSkipped(): void
    {
        $this->make([...self::PRODUCT, '--skip' => ['test']]);

        self::assertFileDoesNotExist($this->dir . '/tests/Functional/ProductResourceTest.php');
        self::assertFileExists($this->dir . '/src/Entity/Product.php');
    }

    public function testSkeletonCanBeOverridden(): void
    {
        new Filesystem()->dumpFile($this->dir . '/templates/bundles/CrudKitBundle/maker/form.tpl.php', '// custom <?= $v[\'class\'] ?>');

        $this->make(self::PRODUCT);

        self::assertSame('// custom Product', $this->read('src/Form/ProductType.php'));
    }

    public function testOptionalFieldsAndCreationTest(): void
    {
        $this->make(['class' => 'Note', '--field' => ['title:string', 'body:text?', 'pinned:boolean', 'dueAt:datetime?', 'category:relation:Category.name?']]);

        $entity = $this->read('src/Entity/Note.php');
        self::assertStringContainsString('private ?string $body = null;', $entity);
        self::assertStringContainsString('#[ORM\\JoinColumn(nullable: true)]', $entity);
        self::assertStringContainsString('public function isPinned(): bool', $entity);
        self::assertStringContainsString("'note[title]' => 'Sample Title'", $this->read('tests/Functional/NoteResourceTest.php'));
    }

    public function testEmailFieldIsValidatedAsAnAddress(): void
    {
        $this->make(['class' => 'Customer', '--field' => ['email:email'], '--search' => 'email']);

        self::assertStringContainsString("#[Assert\\Email(mode: 'strict')]", $this->read('src/Entity/Customer.php'));
        self::assertStringContainsString("->add('email', EmailType::class, ['empty_data' => '', 'width' => 'half'])", $this->read('src/Form/CustomerType.php'));
        self::assertStringContainsString("'customer[email]' => 'sample@example.com'", $this->read('tests/Functional/CustomerResourceTest.php'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'lowercase class' => [['class' => 'product', '--field' => ['name:string']]];
        yield 'SQL keyword' => [['class' => 'Order', '--field' => ['name:string']]];
        yield 'unknown type' => [['class' => 'Thing', '--field' => ['name:varchar']]];
        yield 'id field' => [['class' => 'Thing', '--field' => ['id:integer']]];
        yield 'injection in a name' => [['class' => 'Thing', '--field' => ["name');exit;//:string"]]];
        yield 'relation without label' => [['class' => 'Thing', '--field' => ['owner:relation:Customer']]];
        yield 'sort on text' => [['class' => 'Thing', '--field' => ['body:text'], '--sortable' => 'body']];
        yield 'filter on a long text' => [['class' => 'Thing', '--field' => ['body:text'], '--filter' => 'body']];
        yield 'filter on an unknown field' => [['class' => 'Thing', '--field' => ['title:string'], '--filter' => 'nope']];
        yield 'search on a number' => [['class' => 'Thing', '--field' => ['stock:integer'], '--search' => 'stock']];
        yield 'duplicate field' => [['class' => 'Thing', '--field' => ['name:string', 'name:text']]];
        yield 'bad length' => [['class' => 'Thing', '--field' => ['name:string:0']]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidInputs')]
    public function testInvalidInputWritesNothing(array $input): void
    {
        $tester = $this->make($input);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame([], array_values(array_diff((array) scandir($this->dir), ['.', '..'])));
    }

    public function testInteractiveModeAsksForTheFieldsAndTheLists(): void
    {
        // Fields, one per line: an invalid one is asked again, an empty line ends the list
        $tester = $this->make(['class' => 'Book'], ['title:string', 'pages:nope', 'pages:integer', '', 'title', 'title', 'pages', 'yes']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $entity = $this->read('src/Entity/Book.php');
        self::assertStringContainsString('private string $title', $entity);
        self::assertStringContainsString('private ?int $pages', $entity);
        self::assertStringContainsString('#[Sortable', $entity);
        self::assertStringContainsString('#[Searchable]', $entity);
        self::assertStringContainsString('#[Filter]', $entity);
        self::assertStringContainsString('->api()', $this->read('src/Resource/BookResource.php'));
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string>|null    $answers answers of the interactive mode (null: not interactive)
     */
    private function make(array $input, ?array $answers = null): CommandTester
    {
        $renderer = new SkeletonRenderer($this->dir);
        $command = new MakeResourceCommand([
            new EntityGenerator($renderer),
            new FormGenerator($renderer),
            new DefinitionGenerator($renderer),
            new TestGenerator($renderer, 'App\\Entity\\User'),
            new TranslationGenerator($this->dir, ['en', 'fr']),
        ], $this->dir);

        $tester = new CommandTester($command);
        if (null !== $answers) {
            $tester->setInputs($answers);
        }
        $tester->execute($input, ['interactive' => null !== $answers]);

        return $tester;
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->dir . '/' . $path);
    }
}
