<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture\App;

use Doctrine\ORM\Mapping as ORM;
use MulerTech\PasskeyBundle\Security\SessionGenerationInterface;
use MulerTech\PasskeyBundle\Security\SessionGenerationTrait;

/**
 * A user who can sign out their other devices.
 */
#[ORM\Entity]
class Member extends Account implements SessionGenerationInterface
{
    use SessionGenerationTrait;
}
