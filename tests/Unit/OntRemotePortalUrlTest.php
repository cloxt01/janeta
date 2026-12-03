<?php

namespace Tests\Unit;

use App\Support\OntRemotePortalUrl;
use Tests\TestCase;

class OntRemotePortalUrlTest extends TestCase
{
    public function test_it_builds_a_remote_portal_url_from_a_valid_wan_ip(): void
    {
        config(['janeta.ont_remote_portal_url' => 'https://{ip}:8443/admin']);

        $this->assertSame(
            'https://192.0.2.10:8443/admin',
            OntRemotePortalUrl::forIp('192.0.2.10')
        );
    }

    public function test_it_rejects_invalid_ips_and_non_ip_portal_hosts(): void
    {
        config(['janeta.ont_remote_portal_url' => 'https://portal.example.test/{ip}']);

        $this->assertNull(OntRemotePortalUrl::forIp('not-an-ip'));
        $this->assertNull(OntRemotePortalUrl::forIp('192.0.2.10'));
    }
}
