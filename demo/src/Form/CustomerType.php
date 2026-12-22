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
use Tlenoble\CoreBundle\Form\Type\SectionType;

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
            ->add('identity', SectionType::class, ['label' => 'resource.customer.section.identity', 'translation_domain' => 'resources', 'width' => 'two_thirds'])
            ->add('preferences', SectionType::class, ['label' => 'resource.customer.section.preferences', 'translation_domain' => 'resources', 'width' => 'third']);
        $builder->get('identity')
            ->add('firstName', TextType::class, ['empty_data' => '', 'width' => 'half'])
            ->add('lastName', TextType::class, ['empty_data' => '', 'width' => 'half'])
            ->add('email', EmailType::class, ['empty_data' => '']);
        $builder->get('preferences')
            ->add('birthDate', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false])
            ->add('newsletter', CheckboxType::class, ['required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Customer::class]);
    }
}
