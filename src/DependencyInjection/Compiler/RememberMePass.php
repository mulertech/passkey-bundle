<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\DependencyInjection\Compiler;

use MulerTech\PasskeyBundle\Security\SessionGenerationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * Reads the "remember me" of each firewall: the name of its cookie, and what signs it.
 *
 * A cookie that does not sign the session generation survives the sign-out of the other devices,
 * and nothing shows it: the container refuses to compile instead.
 */
final class RememberMePass implements CompilerPassInterface
{
    private const string HANDLER = 'security.authenticator.remember_me_handler.';
    private const string SIGNATURE_HASHER = 'security.authenticator.remember_me_signature_hasher.';
    private const string PROPERTY = 'sessionGeneration';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('mulertech_passkey.other_devices')) {
            return;
        }

        $users = $container->getDefinition('mulertech_passkey.user_entity_repository');
        $userClass = $users->getArgument('$userClass');
        $userProvider = $users->getArgument('$userProvider');
        if (!$userProvider instanceof Reference || !\is_string($userClass)
            || !is_subclass_of($userClass, SessionGenerationInterface::class)
        ) {
            return;
        }

        $cookies = [];
        foreach ($container->findTaggedServiceIds('security.remember_me_handler') as $id => $tags) {
            if (!str_starts_with($id, self::HANDLER)) {
                continue;
            }

            $firewall = substr($id, \strlen(self::HANDLER));
            $handler = $container->getDefinition($id);
            $cookies[$firewall] = $this->cookieName($handler);

            if ($this->loadsUsersFrom($container, $handler, (string) $userProvider)) {
                $this->requireGeneration($container, $firewall, $handler, $userClass);
            }
        }

        $container->getDefinition('mulertech_passkey.other_devices')->setArgument('$rememberMeCookies', $cookies);
    }

    private function cookieName(Definition $handler): string
    {
        foreach ($handler->getArguments() as $argument) {
            if (\is_array($argument) && \is_string($argument['name'] ?? null)) {
                return $argument['name'];
            }
        }

        throw new \LogicException('The "remember me" handler of Symfony no longer carries the name of its cookie.');
    }

    /**
     * A firewall signing in the users of another provider has no generation to sign.
     */
    private function loadsUsersFrom(ContainerBuilder $container, Definition $definition, string $provider): bool
    {
        foreach ($definition->getArguments() as $argument) {
            $references = $argument instanceof IteratorArgument ? $argument->getValues() : [$argument];
            foreach ($references as $reference) {
                if (!$reference instanceof Reference) {
                    continue;
                }

                $id = (string) $reference;
                if ($id === $provider) {
                    return true;
                }

                // A chain provider holds the ones it goes through.
                if (str_starts_with($id, 'security.user.provider.') && $container->hasDefinition($id)
                    && $this->loadsUsersFrom($container, $container->getDefinition($id), $provider)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param class-string $userClass
     */
    private function requireGeneration(ContainerBuilder $container, string $firewall, Definition $handler, string $userClass): void
    {
        $inDatabase = !$container->hasDefinition(self::SIGNATURE_HASHER.$firewall);
        // Read by position, never by searching the arguments: the secrets are a list as well, and
        // this one ends up in the message.
        $signed = $inDatabase
            ? $handler->getArguments()['index_6'] ?? []
            : $container->getDefinition(self::SIGNATURE_HASHER.$firewall)->getArgument(1);
        $signed = \is_array($signed) ? array_filter($signed, \is_string(...)) : [];

        if (\in_array(self::PROPERTY, $signed, true)) {
            return;
        }

        $signed = array_diff($signed, ['password']);
        if (is_subclass_of($userClass, PasswordAuthenticatedUserInterface::class)) {
            array_unshift($signed, 'password');
        }

        throw new InvalidConfigurationException(\sprintf('The "remember me" cookies of the firewall "%1$s" would survive the sign-out of the other devices: "%2$s" implements %3$s, and the cookies do not carry its session generation. Write in config/packages/security.yaml, under security.firewalls.%1$s.remember_me: "signature_properties: [%4$s]"%5$s.', $firewall, $userClass, SessionGenerationInterface::class, implode(', ', [...$signed, self::PROPERTY]), $inDatabase ? ' (with "token_provider", this line takes effect from Symfony 8.2 on: remove "token_provider" below that version)' : ''));
    }
}
