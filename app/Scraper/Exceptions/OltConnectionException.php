<?php

namespace App\Scraper\Exceptions;

class OltConnectionException extends ScraperException
{
    protected int $status = 502;

    protected string $errorCode = 'olt_unreachable';
}
