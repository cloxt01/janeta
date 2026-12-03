<?php

namespace App\Scraper\Exceptions;

class OltInactiveException extends ScraperException
{
    protected int $status = 409;

    protected string $errorCode = 'olt_inactive';
}
