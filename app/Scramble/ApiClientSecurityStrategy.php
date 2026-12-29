<?php

namespace App\Scramble;

use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;
use Dedoc\Scramble\Support\Generator\SecurityScheme;

/**
 * Keeps Scramble's config cache-safe while documenting JANETA API client auth.
 */
class ApiClientSecurityStrategy extends MiddlewareAuthSecurityStrategy
{
    public function __construct()
    {
        parent::__construct(
            ['api.client'],
            SecurityScheme::apiKey('header', 'X-API-Key'),
        );
    }
}
