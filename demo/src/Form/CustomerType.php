<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Explicit whitelist of the editable fields: a field missing here can never be submitted.
 *
 * @extends AbstractType<Customer>
 */
final class CustomerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['empty_data' => '', 'width' => 'half'])
            ->add('lastName', TextType::class, ['empty_data' => '', 'width' => 'half'])
            ->add('email', EmailType::class, ['empty_data' => '', 'width' => 'half'])
            ->add('birthDate', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false, 'width' => 'quarter'])
            ->add('newsletter', CheckboxType::class, ['required' => false, 'width' => 'quarter'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Customer::class]);
    }
}
