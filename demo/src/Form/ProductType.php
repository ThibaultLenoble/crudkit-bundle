<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Category;
use App\Entity\Product;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Explicit whitelist of the editable fields: a field missing here can never be submitted.
 *
 * @extends AbstractType<Product>
 */
final class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['empty_data' => '', 'width' => 'two_thirds'])
            ->add('category', EntityType::class, ['class' => Category::class, 'choice_label' => 'name', 'width' => 'third'])
            ->add('description', TextareaType::class, ['required' => false])
            ->add('price', NumberType::class, ['input' => 'string', 'scale' => 2, 'width' => 'third'])
            ->add('stock', IntegerType::class, ['width' => 'third'])
            ->add('active', CheckboxType::class, ['required' => false, 'width' => 'third'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Product::class]);
    }
}
