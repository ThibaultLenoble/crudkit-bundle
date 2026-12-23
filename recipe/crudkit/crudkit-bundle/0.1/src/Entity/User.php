<?php

declare(strict_types=1);

namespace App\Entity;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\Mapping as ORM;

/**
 * The back-office users. Add your own fields here.
 */
#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User extends AbstractUser
{
}
