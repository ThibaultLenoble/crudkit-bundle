<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Ui;

use CrudKit\Bundle\Form\Ui\SectionType;
use CrudKit\Bundle\Tests\App\Entity\Product;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Twig\Environment;

final class FormSectionTest extends KernelTestCase
{
    public function testSectionsAreCardsWithTheirOwnGrid(): void
    {
        $html = new Crawler($this->render($this->form(new Product())));

        $sections = $html->filter('form.c-form > .c-grid > section.c-card.c-form-section');
        self::assertCount(2, $sections);
        self::assertStringContainsString('c-field--two_thirds', (string) $sections->first()->attr('class'));
        self::assertSame('General', $sections->first()->filter('h2.c-form-section__title')->text());
        self::assertCount(1, $sections->first()->filter('.c-grid input[name="product[general][name]"]'));
        self::assertCount(1, $sections->last()->filter('.c-grid .c-field--half input[name="product[pricing][price]"]'));
    }

    public function testSectionFieldsEditTheObjectOfTheForm(): void
    {
        $product = new Product();
        $form = $this->form($product);

        $form->submit(['general' => ['name' => 'Lamp'], 'pricing' => ['price' => '25']]);

        self::assertTrue($form->isSynchronized());
        self::assertSame('Lamp', $product->getName());
        self::assertSame(25, $product->getPrice());
    }

    public function testSideSectionsGoInTheRightColumn(): void
    {
        $html = new Crawler($this->render($this->form(new Product(), [
            'general' => [],
            'notes' => [],
            'pricing' => ['column' => 'side'],
            'publication' => ['column' => 'side'],
        ])));

        $columns = $html->filter('form.c-form > .c-form-columns');
        self::assertCount(1, $columns);
        // Each column stacks its own sections, in the order of the form
        self::assertSame(['General', 'Notes'], $columns->filter('.c-form-columns__main > section h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(['Pricing', 'Publication'], $columns->filter('.c-form-columns__side > section h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(1, $columns->filter('.c-form-columns__side input[name="product[pricing][price]"]'));
    }

    public function testWithoutSideSectionsTheFormKeepsOneGrid(): void
    {
        $html = new Crawler($this->render($this->form(new Product())));

        self::assertCount(0, $html->filter('.c-form-columns'));
    }

    public function testSideSectionFieldsStillEditTheObject(): void
    {
        $product = new Product();
        $form = $this->form($product, ['general' => [], 'pricing' => ['column' => 'side']]);

        $form->submit(['general' => ['name' => 'Lamp'], 'pricing' => ['price' => '25']]);

        self::assertSame(25, $product->getPrice());
    }

    public function testAnUnknownColumnIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(new Product(), ['general' => ['column' => 'left']]);
    }

    /**
     * @param array<string, array<string, string>>|null $sections options of each section, by name; null for the two default sections
     *
     * @return FormInterface<mixed>
     */
    private function form(Product $product, ?array $sections = null): FormInterface
    {
        $factory = self::getContainer()->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        $sections ??= ['general' => ['width' => 'two_thirds'], 'pricing' => ['width' => 'third']];
        $builder = $factory->createNamedBuilder('product', FormType::class, $product, ['csrf_protection' => false, 'data_class' => Product::class]);
        foreach ($sections as $name => $options) {
            $builder->add($name, SectionType::class, ['label' => ucfirst($name)] + $options);
        }
        $builder->get('general')->add('name', TextType::class);
        if ($builder->has('pricing')) {
            $builder->get('pricing')->add('price', IntegerType::class, ['width' => 'half']);
        }

        return $builder->getForm();
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function render(FormInterface $form): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate('{{ form(form) }}')->render(['form' => $form->createView()]);
    }
}
