<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User extends AbstractUser
{
}
