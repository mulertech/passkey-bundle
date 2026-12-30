<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use MulerTech\PasskeyBundle\MulerTechPasskeyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Webauthn\Bundle\WebauthnBundle;

/**
 * An application carrying the bundle the way the README installs it: a firewall with a password
 * form and a "remember me" cookie, and a database in a file, which outlives each request.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private readonly string $directory;

    /**
     * @param class-string              $userClass
     * @param array<string, mixed>|null $rememberMe
     * @param array<string, mixed>      $security   merged over the security configuration
     */
    public function __construct(
        private readonly string $userClass = Visitor::class,
        private readonly ?array $rememberMe = [],
        private readonly bool $withNonce = true,
        private readonly array $security = [],
    ) {
        $this->directory = sys_get_temp_dir().'/passkey-bundle-'.bin2hex(random_bytes(6));

        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new WebauthnBundle();
        yield new MulerTechPasskeyBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return $this->directory.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->directory.'/log';
    }

    /**
     * PHP keeps a loaded class for the whole process: two kernels sharing the name of their
     * container would share the container of the first one, database included.
     */
    protected function getContainerClass(): string
    {
        return parent::getContainerClass().str_replace('-', '', basename($this->directory));
    }

    public function removeFiles(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function page(): Response
    {
        return new Response('page');
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['default_path' => __DIR__],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->directory.'/data.db'],
            'orm' => ['mappings' => ['App' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__,
                'prefix' => __NAMESPACE__,
            ]]],
        ]);

        $firewall = [
            'lazy' => true,
            'provider' => 'app_user_provider',
            'form_login' => ['login_path' => 'login', 'check_path' => 'login'],
        ];
        if (null !== $this->rememberMe) {
            $firewall['remember_me'] = $this->rememberMe + ['secret' => 'test'];
        }

        $container->extension('security', array_replace_recursive([
            'password_hashers' => [$this->userClass => 'plaintext'],
            'providers' => ['app_user_provider' => ['entity' => ['class' => $this->userClass, 'property' => 'email']]],
            'firewalls' => ['main' => $firewall],
        ], $this->security));

        $container->extension('webauthn', [
            'creation_profiles' => ['default' => ['rp' => ['id' => 'example.test']]],
            'request_profiles' => ['default' => []],
        ]);

        $container->extension('mulertech_passkey', [
            'user_class' => $this->userClass,
            'register_options_url' => '/passkey/register/options',
            'register_url' => '/passkey/register',
        ]);

        $services = $container->services();
        $services->set('logger', \Psr\Log\NullLogger::class);
        if ($this->withNonce) {
            $services->set(NonceExtension::class)->tag('twig.extension');
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@MulerTechPasskeyBundle/config/routes.yaml')->prefix('/passkeys');
        $routes->add('login', '/login')->controller([$this, 'page']);
    }
}
