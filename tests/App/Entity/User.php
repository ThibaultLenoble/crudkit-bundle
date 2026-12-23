<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Entity;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User extends AbstractUser
{
}
