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
use Symfony\Component\Security\Http\SecurityRequestAttributes;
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
        self::assertTrue($browser->getResponse()->isRedirect('http://localhost/'), $this->refusal($browser));
    }

    /**
     * A refused sign-in and a crash both miss the redirect: the message tells them apart.
     */
    private function refusal(KernelBrowser $browser): string
    {
        $response = $browser->getResponse();
        $request = $browser->getRequest();
        $error = $request->hasSession() ? $request->getSession()->get(SecurityRequestAttributes::AUTHENTICATION_ERROR) : null;

        $causes = [];
        for ($cause = $error; $cause instanceof \Throwable; $cause = $cause->getPrevious()) {
            $causes[] = $cause::class.': '.$cause->getMessage();
        }

        return \sprintf(
            "Not signed in.\nStatus: %d\nLocation: %s\nException: %s (%s)\nSign-in error: %s",
            $response->getStatusCode(),
            $response->headers->get('Location') ?? 'none',
            rawurldecode($response->headers->get('X-Debug-Exception') ?? 'none'),
            rawurldecode($response->headers->get('X-Debug-Exception-File') ?? 'no file'),
            [] === $causes ? 'none' : implode(' <- ', $causes),
        );
    }
}
