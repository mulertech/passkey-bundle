<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\DependencyInjection;

use MulerTech\PasskeyBundle\Tests\Fixture\App\Member;
use MulerTech\PasskeyBundle\Tests\Fixture\App\TestKernel;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Visitor;
use MulerTech\PasskeyBundle\Tests\Functional\ApplicationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Compiled with the real security bundle: the check reads what Symfony makes of the
 * configuration, and a hand-written definition would only confirm the reading itself.
 */
final class RememberMePassTest extends ApplicationTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function incompleteConfigurations(): iterable
    {
        yield 'nothing declared' => [[], 'signature_properties: [password, sessionGeneration]'];
        yield 'other properties' => [
            ['signature_properties' => ['password', 'email']],
            'signature_properties: [password, email, sessionGeneration]',
        ];
        yield 'cookies kept in the database' => [
            ['token_provider' => ['doctrine' => true]],
            'signature_properties: [password, sessionGeneration]',
        ];
    }

    /**
     * @param array<string, mixed> $rememberMe
     */
    #[DataProvider('incompleteConfigurations')]
    public function testRefusesCookiesThatWouldSurvive(array $rememberMe, string $line): void
    {
        try {
            $this->start(new TestKernel(Member::class, $rememberMe + ['secret' => 'the-signing-secret']));
            self::fail('The container compiled.');
        } catch (InvalidConfigurationException $exception) {
            self::assertStringContainsString($line, $exception->getMessage());
            self::assertStringContainsString('security.firewalls.main.remember_me', $exception->getMessage());
            self::assertStringNotContainsString('the-signing-secret', $exception->getMessage());
        }
    }

    public function testRefusesThemBehindAChainOfProviders(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->start(new TestKernel(Member::class, security: [
            'providers' => ['everyone' => ['chain' => ['providers' => ['app_user_provider']]]],
            'firewalls' => ['main' => ['provider' => 'everyone']],
        ]));
    }

    /**
     * @return iterable<string, array{TestKernel}>
     */
    public static function acceptedConfigurations(): iterable
    {
        $signed = ['signature_properties' => ['password', 'sessionGeneration']];

        yield 'signed' => [new TestKernel(Member::class, $signed)];
        yield 'no remember me' => [new TestKernel(Member::class, null)];
        yield 'user without the interface' => [new TestKernel(Visitor::class)];
        yield 'firewall of other users' => [new TestKernel(Member::class, $signed, security: [
            'providers' => ['operators' => ['memory' => ['users' => ['root' => ['password' => 'secret']]]]],
            'firewalls' => ['operators' => [
                'pattern' => '^/operators',
                'provider' => 'operators',
                'http_basic' => true,
                'remember_me' => ['secret' => 'test'],
            ]],
        ])];
    }

    #[DataProvider('acceptedConfigurations')]
    public function testCompilesEverythingElse(TestKernel $kernel): void
    {
        $this->start($kernel);

        self::assertTrue($kernel->getContainer()->has('kernel'));
    }
}
