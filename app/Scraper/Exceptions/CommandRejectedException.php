<?php

namespace App\Scraper\Exceptions;

class CommandRejectedException extends ScraperException
{
    protected int $status = 500;

    protected string $errorCode = 'command_rejected';
}
