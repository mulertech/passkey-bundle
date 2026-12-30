<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Security;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The generation of a user's sessions, mapping included.
 */
trait SessionGenerationTrait
{
    #[ORM\Column(name: 'session_generation')]
    private int $sessionGeneration = 0;

    public function getSessionGeneration(): int
    {
        return $this->sessionGeneration;
    }

    public function endEverySession(): void
    {
        ++$this->sessionGeneration;
    }

    /**
     * Compares the user of a session with the stored one: any difference ends the session.
     *
     * Symfony makes none of its own comparisons on a user that has this method, so they are all
     * here: without them, a changed password or a withdrawn role would leave the session open.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self
            || $this->sessionGeneration !== $user->getSessionGeneration()
            || $this->getUserIdentifier() !== $user->getUserIdentifier()
        ) {
            return false;
        }

        $roles = array_unique($this->getRoles());
        $storedRoles = array_unique($user->getRoles());
        if (\count($roles) !== \count($storedRoles) || [] !== array_diff($roles, $storedRoles)) {
            return false;
        }

        if (!$this instanceof PasswordAuthenticatedUserInterface || !$user instanceof PasswordAuthenticatedUserInterface) {
            return true;
        }

        // A user may keep its password out of the session, or only the crc32c of its hash.
        $password = $this->getPassword();
        $storedPassword = $user->getPassword();

        return null === $password
            || $password === $storedPassword
            || (8 === \strlen($password) && hash('crc32c', $storedPassword ?? '') === $password);
    }
}
