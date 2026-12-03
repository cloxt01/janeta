<?php

namespace App\Scraper\Exceptions;

class OntNotFoundException extends ScraperException
{
    protected int $status = 404;

    protected string $errorCode = 'ont_not_found';
}
