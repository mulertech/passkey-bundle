<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Security;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

/**
 * Ends the sessions and the "remember me" cookies of every device but the one asking.
 */
final readonly class OtherDevices
{
    /**
     * @param array<string, string> $rememberMeCookies name of the cookie, by firewall
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FirewallMap $firewallMap,
        private ?RememberMeHandlerInterface $rememberMe,
        private array $rememberMeCookies,
    ) {
    }

    public function signOut(SessionGenerationInterface $user, Request $request): void
    {
        if (!$this->entityManager->contains($user)) {
            throw new \LogicException(\sprintf('The other devices stay signed in: the user provider returns a "%s" that Doctrine does not manage, so its session generation cannot be saved.', $user::class));
        }

        $user->endEverySession();
        $this->entityManager->flush();

        // The session of this device takes the new generation at the end of the request; its
        // cookie carries the previous one and has to be issued again.
        $firewall = $this->firewallMap->getFirewallConfig($request)?->getName();
        $cookie = $this->rememberMeCookies[$firewall ?? ''] ?? null;
        if (null !== $cookie && $request->cookies->has($cookie)) {
            $this->rememberMe?->createRememberMeCookie($user);
        }
    }
}
