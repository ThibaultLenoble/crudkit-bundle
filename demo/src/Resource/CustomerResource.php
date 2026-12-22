<?php

declare(strict_types=1);

namespace App\Resource;

use App\Entity\Customer;
use App\Form\CustomerType;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;

final class CustomerResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('customer', Customer::class)
            ->form(CustomerType::class)
            ->listField('firstName')
            ->listField('lastName', sortable: true)
            ->listField('email', sortable: true)
            ->listField('birthDate')
            ->listField('newsletter')
            ->showField('firstName')
            ->showField('lastName')
            ->showField('email')
            ->showField('birthDate')
            ->showField('newsletter')
            ->search('firstName', 'lastName', 'email')
            ->sortBy('lastName')
            ->menu('sales', order: 10, icon: 'users');
    }
}
