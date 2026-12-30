<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Functional;

use MulerTech\PasskeyBundle\Security\OtherDevices;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Member;
use MulerTech\PasskeyBundle\Tests\Fixture\App\TestKernel;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Visitor;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

final class OtherDevicesTest extends ApplicationTestCase
{
    private const string BUTTON = 'Sign out the other devices';
    private const array SIGNED = ['signature_properties' => ['password', 'sessionGeneration']];

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function rememberMeCookies(): iterable
    {
        yield 'default name' => [self::SIGNED, 'REMEMBERME'];
        yield 'name of the firewall' => [self::SIGNED + ['name' => 'STAY'], 'STAY'];
    }

    /**
     * @param array<string, mixed> $rememberMe
     */
    #[DataProvider('rememberMeCookies')]
    public function testTheOtherDevicesAreSignedOutAndThisOneStays(array $rememberMe, string $name): void
    {
        $kernel = new TestKernel(Member::class, $rememberMe);
        $browser = $this->browser($kernel);
        $this->save($kernel, new Member('ada@example.com'));

        $this->signIn($browser, remember: true);
        $lost = $this->cookies($browser);
        self::assertTrue($this->isSignedIn($browser, $lost['MOCKSESSID']), 'session of the other device, before');
        self::assertTrue($this->isSignedIn($browser, $lost[$name]), 'other device remembered, before');

        $browser->restart();
        $this->signIn($browser, remember: true);
        $browser->request('GET', '/passkeys/');
        $browser->submitForm(self::BUTTON);
        self::assertTrue($browser->getResponse()->isRedirect('/passkeys/'));
        $kept = $this->cookies($browser);

        self::assertTrue($this->isSignedIn($browser, $kept['MOCKSESSID']), 'session of this device');
        self::assertTrue($this->isSignedIn($browser, $kept[$name]), 'this device remembered');
        self::assertFalse($this->isSignedIn($browser, $lost['MOCKSESSID']), 'session of the other device');
        self::assertFalse($this->isSignedIn($browser, $lost[$name]), 'other device remembered');
    }

    public function testADeviceThatWasNotRememberedStaysSo(): void
    {
        $kernel = new TestKernel(Member::class, self::SIGNED);
        $browser = $this->browser($kernel);
        $this->save($kernel, new Member('ada@example.com'));
        $this->signIn($browser);
        $browser->request('GET', '/passkeys/');
        $browser->submitForm(self::BUTTON);

        self::assertSame(1, $this->generation($kernel));
        self::assertArrayNotHasKey('REMEMBERME', $this->cookies($browser));
    }

    public function testWorksWithoutARememberMe(): void
    {
        $kernel = new TestKernel(Member::class, null);
        $browser = $this->browser($kernel);
        $this->save($kernel, new Member('ada@example.com'));
        $this->signIn($browser);
        $browser->request('GET', '/passkeys/');
        $browser->submitForm(self::BUTTON);

        self::assertSame(1, $this->generation($kernel));
        self::assertTrue($this->isSignedIn($browser, $this->cookies($browser)['MOCKSESSID']));
    }

    public function testAnExpiredTokenSignsNobodyOutAndSaysSo(): void
    {
        $kernel = new TestKernel(Member::class, self::SIGNED);
        $browser = $this->browser($kernel);
        $this->save($kernel, new Member('ada@example.com'));
        $this->signIn($browser);
        $browser->request('POST', '/passkeys/sign-out-other-devices', ['_token' => 'expired']);

        self::assertTrue($browser->getResponse()->isRedirect('/passkeys/'));
        self::assertSame(0, $this->generation($kernel));
        self::assertSame(
            ['error' => ['The page has expired, nothing was changed. Please try again.']],
            $browser->getRequest()->getSession()->getBag('flashes')->all(),
        );
    }

    public function testNothingIsOfferedToAUserWithoutTheInterface(): void
    {
        $kernel = new TestKernel(Visitor::class);
        $browser = $this->browser($kernel);
        $this->save($kernel, new Visitor('ada@example.com'));
        $this->signIn($browser);

        $browser->request('GET', '/passkeys/');
        self::assertSame(200, $browser->getResponse()->getStatusCode());
        self::assertStringNotContainsString(self::BUTTON, (string) $browser->getResponse()->getContent());

        $browser->request('POST', '/passkeys/sign-out-other-devices');
        self::assertSame(404, $browser->getResponse()->getStatusCode());

        $columns = $this->entityManager($kernel)->getClassMetadata(Visitor::class)->getColumnNames();
        self::assertNotContains('session_generation', $columns);
    }

    /**
     * Saving a user Doctrine does not know would change nothing, and the message would still claim
     * the devices are signed out.
     */
    public function testRefusesAUserThatCannotBeSaved(): void
    {
        $kernel = new TestKernel(Member::class, self::SIGNED);
        $this->browser($kernel);
        $devices = new OtherDevices($this->entityManager($kernel), $this->createStub(FirewallMap::class), null, []);

        $this->expectException(\LogicException::class);
        $devices->signOut(new Member('ada@example.com'), new Request());
    }

    private function generation(TestKernel $kernel): int
    {
        $entityManager = $this->entityManager($kernel);
        $entityManager->clear();
        $member = $entityManager->getRepository(Member::class)->findOneBy(['email' => 'ada@example.com']);
        self::assertInstanceOf(Member::class, $member);

        return $member->getSessionGeneration();
    }

    /**
     * @return array<string, Cookie>
     */
    private function cookies(KernelBrowser $browser): array
    {
        $cookies = [];
        foreach ($browser->getCookieJar()->all() as $cookie) {
            $cookies[$cookie->getName()] = $cookie;
        }

        return $cookies;
    }

    private function isSignedIn(KernelBrowser $browser, Cookie $cookie): bool
    {
        $browser->restart();
        $browser->getCookieJar()->set($cookie);
        $browser->request('GET', '/passkeys/');

        return 200 === $browser->getResponse()->getStatusCode();
    }
}
