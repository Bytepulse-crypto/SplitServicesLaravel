<?php

namespace App\Exceptions;

use Exception;

class ApiException extends Exception
{
    public function __construct(
        string $message,
        public int $status = 400,
        public mixed $errors = null,
    ) {
        parent::__construct($message);
    }
}
