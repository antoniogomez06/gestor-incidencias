<?php

declare(strict_types=1);

namespace App\Domain;

/** Algo que no se puede hacer, con un mensaje pensado para que lo lea quien usa el programa. */
final class DomainError extends \RuntimeException
{
}
