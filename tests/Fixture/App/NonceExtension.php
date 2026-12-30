<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture\App;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The function `mulertech/csp-bundle` brings to the templates.
 */
final class NonceExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('csp_nonce', static fn (string $handle): string => 'nonce-of-'.$handle)];
    }
}
