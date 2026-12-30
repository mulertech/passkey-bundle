<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle;

use MulerTech\PasskeyBundle\Controller\PasskeyController;
use MulerTech\PasskeyBundle\DependencyInjection\Compiler\RememberMePass;
use MulerTech\PasskeyBundle\Repository\WebauthnCredentialRepository;
use MulerTech\PasskeyBundle\Repository\WebauthnUserEntityRepository;
use MulerTech\PasskeyBundle\Security\OtherDevices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

final class MulerTechPasskeyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'mulertech_passkey';

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new RememberMePass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('The application user entity, which implements PasskeyUserInterface.')
                ->end()
                ->scalarNode('user_provider')
                    ->defaultValue('security.user.provider.concrete.app_user_provider')
                    ->cannotBeEmpty()
                    ->info('User provider service queried to find an account by its identifier.')
                ->end()
                ->scalarNode('register_options_url')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('Path of the registration options endpoint, as declared in webauthn.controllers.creation.')
                ->end()
                ->scalarNode('register_url')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('Path of the registration result endpoint, as declared in webauthn.controllers.creation.')
                ->end()
                ->scalarNode('template')
                    ->defaultValue('@MulerTechPasskey/passkey/index.html.twig')
                    ->cannotBeEmpty()
                    ->info('Template of the key management page. Overridable in templates/bundles/MulerTechPasskeyBundle/.')
                ->end()
            ->end();
    }

    /**
     * Declares the Doctrine mapping of the entity and names the repositories to web-auth.
     *
     * Both blocks are laid down before the application's own configuration, never after: a
     * project wanting its own repositories declares them and wins.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'MulerTechPasskeyBundle' => [
                        'type' => 'attribute',
                        'dir' => \dirname(__DIR__).'/src/Entity',
                        'prefix' => 'MulerTech\PasskeyBundle\Entity',
                        'is_bundle' => false,
                    ],
                ],
            ],
        ]);

        $webauthn = [
            'credential_repository' => WebauthnCredentialRepository::class,
            'user_repository' => WebauthnUserEntityRepository::class,
        ];

        // web-auth fills any block lacking this key with a default profile that sets the deprecated
        // rp.name. The empty key spares the application declaring its profiles; one declaring none
        // keeps the default profile it relies on.
        if ([] !== array_column($builder->getExtensionConfig('webauthn'), 'creation_profiles')) {
            $webauthn['creation_profiles'] = [];
        }

        $builder->prependExtensionConfig('webauthn', $webauthn);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $userClass = $config['user_class'];
        $userProvider = $config['user_provider'];
        $template = $config['template'];
        $registerOptionsUrl = $config['register_options_url'];
        $registerUrl = $config['register_url'];

        if (!\is_string($userClass) || !\is_string($userProvider) || !\is_string($template)
            || !\is_string($registerOptionsUrl) || !\is_string($registerUrl)
        ) {
            throw new \InvalidArgumentException('mulertech_passkey: every option must be a string.');
        }

        $services = $container->services();

        // Identifiant = nom de classe, contrairement à la convention des autres bundles maison :
        // Doctrine résout un dépôt d'entité par le `repositoryClass` de l'entité, et va le chercher
        // dans le localisateur construit à partir du tag. Ce localisateur est indexé par
        // identifiant de service, et un alias n'y figure pas. Sous un identifiant court, le dépôt
        // reste introuvable dès que Doctrine en a besoin lui-même, par exemple pour résoudre une
        // entité passée en paramètre de route.
        $services->set(WebauthnCredentialRepository::class)
            ->args([new Reference('doctrine'), new Reference('request_stack')])
            ->tag('doctrine.repository_service')
            ->public();
        $services->alias('mulertech_passkey.credential_repository', WebauthnCredentialRepository::class);

        $services->set('mulertech_passkey.user_entity_repository', WebauthnUserEntityRepository::class)
            ->args([
                '$userProvider' => new Reference($userProvider),
                '$entityManager' => new Reference('doctrine.orm.entity_manager'),
                '$userClass' => $userClass,
            ]);
        $services->alias(WebauthnUserEntityRepository::class, 'mulertech_passkey.user_entity_repository')
            ->public();

        $services->set('mulertech_passkey.other_devices', OtherDevices::class)
            ->args([
                '$entityManager' => new Reference('doctrine.orm.entity_manager'),
                '$firewallMap' => new Reference('security.firewall.map'),
                // Absent when no firewall has a "remember me".
                '$rememberMe' => new Reference(RememberMeHandlerInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$rememberMeCookies' => [],
            ]);

        // Le contrôleur étend AbstractController, qui souscrit à des services par
        // ServiceSubscriberInterface. Lui passer le conteneur entier ne suffit pas : ses
        // dépendances y sont privées, et `render()` refuse de s'exécuter faute de trouver Twig.
        // L'autowiring appelle son `setContainer` avec le localisateur que la souscription
        // construit, c'est-à-dire celui qui contient réellement twig, router et les autres.
        $services->set('mulertech_passkey.controller', PasskeyController::class)
            ->autowire()
            ->autoconfigure()
            ->args([
                '$userEntities' => new Reference('mulertech_passkey.user_entity_repository'),
                '$credentials' => new Reference('mulertech_passkey.credential_repository'),
                '$otherDevices' => new Reference('mulertech_passkey.other_devices'),
                '$translator' => new Reference('translator'),
                '$template' => $template,
                '$registerOptionsUrl' => $registerOptionsUrl,
                '$registerUrl' => $registerUrl,
            ]);
        $services->alias(PasskeyController::class, 'mulertech_passkey.controller')
            ->public();
    }
}
