<?php

namespace VisitorQuery\Laravel\Exceptions;

/** The API answered with an error, or with something unexpected. */
class ApiException extends VisitorQueryException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message, $status);
    }
}
