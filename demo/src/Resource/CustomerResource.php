<?php

declare(strict_types=1);

namespace App\Resource;

use App\Entity\Customer;
use App\Form\CustomerType;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;

final class CustomerResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('customer', Customer::class)
            ->form(CustomerType::class)
            ->listField('firstName')
            ->listField('lastName')
            ->listField('email')
            ->listField('birthDate')
            ->listField('newsletter')
            ->showField('firstName')
            ->showField('lastName')
            ->showField('email')
            ->showField('birthDate')
            ->showField('newsletter')
            // Shown in the row of filters; the first name and the email wait behind "more"
            ->primaryFilters('lastName', 'newsletter', 'birthDate')
            ->menu('sales', order: 10, icon: 'users');
    }
}
