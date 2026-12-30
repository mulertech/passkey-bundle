<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Functional;

use MulerTech\PasskeyBundle\Tests\Fixture\App\TestKernel;
use Symfony\Component\Routing\RouterInterface;

final class RoutesTest extends ApplicationTestCase
{
    /**
     * PostgreSQL answers an identifier beyond its integer with an error, hence a 500, where an
     * unknown one is simply not found.
     */
    public function testNoRouteAcceptsAnIdentifierTheDatabaseCannotHold(): void
    {
        $kernel = new TestKernel();
        $this->start($kernel);
        $router = $kernel->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $checked = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($name, 'mulertech_passkey_') || !\in_array('id', $route->compile()->getPathVariables(), true)) {
                continue;
            }

            $path = '#^'.$route->getRequirement('id').'$#';
            self::assertMatchesRegularExpression($path, '999999999', $name);
            self::assertDoesNotMatchRegularExpression($path, '2147483648', $name);
            $checked[] = $name;
        }

        self::assertSame(['mulertech_passkey_delete', 'mulertech_passkey_rename'], $checked);
    }
}
