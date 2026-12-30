<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Routing;

/**
 * Identifiers accepted in an address: longer ones can exceed the integer of the database, which
 * answers with an error instead of finding nothing.
 */
final class RouteId
{
    public const string PATTERN = '\d{1,9}';
}
