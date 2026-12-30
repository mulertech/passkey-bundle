<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Functional;

use MulerTech\PasskeyBundle\Security\PasskeyUserInterface;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Member;
use MulerTech\PasskeyBundle\Tests\Fixture\App\TestKernel;
use MulerTech\PasskeyBundle\Tests\Fixture\App\Visitor;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class KeysPageTest extends ApplicationTestCase
{
    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function noncePolicies(): iterable
    {
        yield 'nonce of the site' => [true, '<script nonce="nonce-of-main">'];
        yield 'site without a nonce' => [false, '<script>'];
    }

    /**
     * A module only runs once the page is parsed and its imports are fetched: a form sent before
     * that leaves with no question asked. The listener has to precede the form in the page itself.
     */
    #[DataProvider('noncePolicies')]
    public function testTheConfirmationIsListeningBeforeTheFirstFormAppears(bool $withNonce, string $tag): void
    {
        $html = $this->page(new TestKernel(withNonce: $withNonce));

        $script = strpos($html, $tag);
        self::assertNotFalse($script, $html);
        self::assertStringContainsString('passkeyConfirm', substr($html, $script, (int) strpos($html, '</script>') - $script));
        self::assertLessThan(strpos($html, '<form'), $script);
        self::assertStringContainsString('data-passkey-confirm=', $html);
    }

    /**
     * Two listeners would ask the same question twice.
     */
    public function testTheModuleDoesNotAskAgain(): void
    {
        $module = (string) file_get_contents(\dirname(__DIR__, 2).'/public/passkey.js');

        self::assertFalse(str_contains($module, 'passkeyConfirm'));
    }

    /**
     * The page sits on a background it does not know, light or dark. A colour is only readable
     * there with its own background, or when it is the one of the site. A `dark:` variant follows
     * the system, and would darken the page inside a site that stays light.
     */
    public function testEveryColourIsReadableWhateverTheBackgroundOfTheSite(): void
    {
        $page = new Crawler($this->page(new TestKernel(Member::class, null), new Member('ada@example.com')));

        $coloured = 0;
        foreach ($page->filter('[class]') as $element) {
            self::assertInstanceOf(\DOMElement::class, $element);
            $classes = $element->getAttribute('class');
            $text = preg_match('/(?<![\w:-])text-(white|black|[a-z]+-\d+)/', $classes);
            $background = preg_match('/(?<![\w:-])bg-(white|black|[a-z]+-\d+)/', $classes);

            self::assertSame($background, $text, $classes);
            self::assertStringNotContainsString('dark:', $classes);
            $coloured += $text;
        }
        self::assertGreaterThan(0, $coloured);
    }

    private function page(TestKernel $kernel, PasskeyUserInterface $user = new Visitor('ada@example.com')): string
    {
        $browser = $this->browser($kernel);
        $this->save($kernel, $user);
        $this->signIn($browser);
        $browser->request('GET', '/passkeys/');
        self::assertSame(200, $browser->getResponse()->getStatusCode());

        return (string) $browser->getResponse()->getContent();
    }
}
