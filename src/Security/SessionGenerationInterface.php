<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Security;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * What an application exposes for its users to sign out their other devices.
 *
 * Deleting a passkey takes an access away, but the session and the "remember me" cookie it opened
 * live on. Every session and every cookie carries the generation it was opened under, and ends
 * once the user has moved to the next one.
 *
 * `SessionGenerationTrait` implements it, Doctrine mapping included.
 */
interface SessionGenerationInterface extends UserInterface, EquatableInterface
{
    public function getSessionGeneration(): int;

    /**
     * Takes effect once the user is saved.
     */
    public function endEverySession(): void;
}
