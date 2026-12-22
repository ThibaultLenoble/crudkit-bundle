<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Tlenoble\CoreBundle\Form\Type\SectionType;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;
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

    /**
     * @return FormInterface<mixed>
     */
    private function form(Product $product): FormInterface
    {
        $factory = self::getContainer()->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        $builder = $factory->createNamedBuilder('product', FormType::class, $product, ['csrf_protection' => false, 'data_class' => Product::class])
            ->add('general', SectionType::class, ['label' => 'General', 'width' => 'two_thirds'])
            ->add('pricing', SectionType::class, ['label' => 'Pricing', 'width' => 'third']);
        $builder->get('general')->add('name', TextType::class);
        $builder->get('pricing')->add('price', IntegerType::class, ['width' => 'half']);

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
