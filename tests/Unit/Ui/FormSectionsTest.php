<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Ui;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Tlenoble\CoreBundle\Form\Ui\FormSections;
use Tlenoble\CoreBundle\Form\Ui\SectionType;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;

final class FormSectionsTest extends TestCase
{
    public function testFieldsOfTheSectionsAreListedFlat(): void
    {
        self::assertSame(['name', 'price'], array_keys(FormSections::fields($this->form(new Product()))));
    }

    public function testFlatPayloadReachesTheFieldsOfTheSections(): void
    {
        $product = new Product();
        $form = $this->form($product);

        $form->submit(FormSections::nest($form, ['name' => 'Lamp', 'price' => '25']));

        self::assertTrue($form->isValid());
        self::assertSame('Lamp', $product->getName());
        self::assertSame(25, $product->getPrice());
    }

    public function testUnknownKeyStaysAtTheRootWhereTheFormRefusesIt(): void
    {
        $form = $this->form(new Product());

        // Extra fields are refused by the validation of the root form (see the API tests)
        self::assertSame(['featured' => '1', 'general' => ['name' => 'Lamp']], FormSections::nest($form, ['name' => 'Lamp', 'featured' => '1']));
    }

    /**
     * @return FormInterface<mixed>
     */
    private function form(Product $product): FormInterface
    {
        $builder = Forms::createFormFactory()->createNamedBuilder('', FormType::class, $product, ['data_class' => Product::class])
            ->add('general', SectionType::class)
            ->add('pricing', SectionType::class);
        $builder->get('general')->add('name', TextType::class);
        $builder->get('pricing')->add('price', IntegerType::class);

        return $builder->getForm();
    }
}
