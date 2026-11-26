<?php

declare(strict_types=1);

namespace App\Workflow;

/**
 * A status transition that Changes §9 does not allow. The message is a
 * translation key, so controllers can show it to the user directly.
 */
final class InvalidTransitionException extends \DomainException
{
}
