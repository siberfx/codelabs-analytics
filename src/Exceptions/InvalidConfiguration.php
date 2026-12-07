<?php

namespace Siberfx\CodelabStats\Exceptions;

use RuntimeException;

class InvalidConfiguration extends RuntimeException
{
    /** @param  list<string>  $errors */
    public static function because(array $errors): self
    {
        return new self("CodeLabs Analytics is misconfigured:\n- ".implode("\n- ", $errors));
    }
}
