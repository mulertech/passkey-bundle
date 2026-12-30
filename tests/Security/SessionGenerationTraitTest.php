<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Security;

use MulerTech\PasskeyBundle\Tests\Fixture\App\Member;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Visitor;
use MulerTech\PasskeyBundle\Tests\Fixture\PasswordlessMember;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\UserInterface;

final class SessionGenerationTraitTest extends TestCase
{
    /**
     * @return iterable<string, array{UserInterface}>
     */
    public static function differences(): iterable
    {
        $nextGeneration = new Member('ada@example.com');
        $nextGeneration->endEverySession();

        yield 'generation' => [$nextGeneration];
        yield 'identifier' => [new Member('eve@example.com')];
        yield 'password' => [new Member('ada@example.com', 'another')];
        yield 'role withdrawn' => [new Member('ada@example.com', roles: [])];
        yield 'role granted' => [new Member('ada@example.com', roles: ['ROLE_USER', 'ROLE_ADMIN'])];
        yield 'role replaced' => [new Member('ada@example.com', roles: ['ROLE_ADMIN'])];
        yield 'class' => [new Visitor('ada@example.com')];
    }

    #[DataProvider('differences')]
    public function testAnyDifferenceEndsTheSession(UserInterface $stored): void
    {
        self::assertFalse((new Member('ada@example.com'))->isEqualTo($stored));
    }

    /**
     * @return iterable<string, array{Member, Member}>
     */
    public static function sameUsers(): iterable
    {
        $stored = new Member('ada@example.com', 'a-hash', ['ROLE_USER', 'ROLE_ADMIN']);

        yield 'identical' => [clone $stored, $stored];
        yield 'roles in another order' => [new Member('ada@example.com', 'a-hash', ['ROLE_ADMIN', 'ROLE_USER']), $stored];
        yield 'password hashed in the session' => [
            new Member('ada@example.com', hash('crc32c', 'a-hash'), ['ROLE_USER', 'ROLE_ADMIN']),
            $stored,
        ];
        yield 'password kept out of the session' => [
            new class('ada@example.com', 'a-hash', ['ROLE_USER', 'ROLE_ADMIN']) extends Member {
                public function getPassword(): ?string
                {
                    return null;
                }
            },
            $stored,
        ];
    }

    #[DataProvider('sameUsers')]
    public function testTheSameUserKeepsTheSession(Member $inSession, Member $stored): void
    {
        self::assertTrue($inSession->isEqualTo($stored));
    }

    public function testAHashedPasswordThatChangedEndsTheSession(): void
    {
        $inSession = new Member('ada@example.com', hash('crc32c', 'a-hash'));

        self::assertFalse($inSession->isEqualTo(new Member('ada@example.com', 'another-hash')));
    }

    public function testAUserWithoutAPasswordIsCompared(): void
    {
        $stored = new PasswordlessMember();
        self::assertTrue((new PasswordlessMember())->isEqualTo($stored));

        $stored->endEverySession();
        self::assertFalse((new PasswordlessMember())->isEqualTo($stored));
    }
}
