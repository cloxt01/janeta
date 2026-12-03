<?php

namespace App\Scraper\Exceptions;

use RuntimeException;

class ScraperException extends RuntimeException
{
    protected int $status = 502;

    protected string $errorCode = 'scraper_error';

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
