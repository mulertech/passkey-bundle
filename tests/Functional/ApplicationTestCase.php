<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use MulerTech\PasskeyBundle\Entity\WebauthnCredential;
use MulerTech\PasskeyBundle\Security\PasskeyUserInterface;
use MulerTech\PasskeyBundle\Tests\Fixture\App\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Drives the bundle inside a whole application, request after request.
 */
abstract class ApplicationTestCase extends TestCase
{
    /** @var list<TestKernel> */
    private array $kernels = [];

    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->shutdown();
            $kernel->removeFiles();
            restore_exception_handler();
        }
        $this->kernels = [];
    }

    protected function browser(TestKernel $kernel): KernelBrowser
    {
        $this->start($kernel);
        $entityManager = $this->entityManager($kernel);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $browser = $kernel->getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $browser);

        return $browser;
    }

    protected function start(TestKernel $kernel): void
    {
        $this->kernels[] = $kernel;
        $kernel->boot();
    }

    protected function entityManager(TestKernel $kernel): EntityManagerInterface
    {
        $entityManager = $kernel->getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected function save(TestKernel $kernel, PasskeyUserInterface $user): void
    {
        $user->setWebauthnUserHandle('handle-1');
        $entityManager = $this->entityManager($kernel);
        $entityManager->persist($user);
        $entityManager->persist(WebauthnCredential::fromRecord(new CredentialRecord(
            'credential-id',
            'public-key',
            ['internal'],
            'none',
            new EmptyTrustPath(),
            Uuid::fromString('00000000-0000-0000-0000-000000000000'),
            'public-key-bytes',
            'handle-1',
            0,
        ), 'MacBook'));
        $entityManager->flush();
        $entityManager->clear();
    }

    protected function signIn(KernelBrowser $browser, bool $remember = false): void
    {
        $browser->request('POST', '/login', [
            '_username' => 'ada@example.com',
            '_password' => 'secret',
        ] + ($remember ? ['_remember_me' => 'on'] : []));
        self::assertTrue($browser->getResponse()->isRedirect('http://localhost/'), 'signed in');
    }
}
