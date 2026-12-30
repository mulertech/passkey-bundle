<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture;

use MulerTech\PasskeyBundle\Security\SessionGenerationInterface;
use MulerTech\PasskeyBundle\Security\SessionGenerationTrait;

/**
 * A user who signs in with a passkey alone.
 */
final class PasswordlessMember implements SessionGenerationInterface
{
    use SessionGenerationTrait;

    public function getUserIdentifier(): string
    {
        return 'ada@example.com';
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
