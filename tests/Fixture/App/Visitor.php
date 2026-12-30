<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture\App;

use Doctrine\ORM\Mapping as ORM;

/**
 * A user of an application that only takes the passkeys.
 */
#[ORM\Entity]
class Visitor extends Account
{
}
