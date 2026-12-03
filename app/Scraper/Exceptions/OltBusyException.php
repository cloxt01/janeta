<?php

namespace App\Scraper\Exceptions;

class OltBusyException extends ScraperException
{
    protected int $status = 429;

    protected string $errorCode = 'olt_busy';

    public int $retryAfter = 15;
}
