<?php

namespace Tests\Unit;

use App\Domain\Security\SsrfGuard;
use App\Support\ApiException;
use PHPUnit\Framework\TestCase;

class SsrfGuardTest extends TestCase
{
    public function test_blocks_private_and_metadata_targets(): void
    {
        $guard = new SsrfGuard;
        foreach ([
            'http://127.0.0.1/latest/meta-data',
            'http://169.254.169.254/',
            'http://10.1.2.3/',
            'http://192.168.1.20/',
            'http://localhost/admin',
            'http://example.com:22/',
            'file:///etc/passwd',
            'http://[::1]/',
        ] as $url) {
            try {
                $guard->assertPublicHttpUrl($url);
                $this->fail('should block '.$url);
            } catch (ApiException $e) {
                $this->assertSame('ssrf_blocked', $e->errorCode);
            }
        }
    }

    public function test_allows_public_ip_classification(): void
    {
        $guard = new SsrfGuard;
        $guard->assertPublicIp('1.1.1.1');
        $this->expectException(ApiException::class);
        $guard->assertPublicIp('::ffff:127.0.0.1');
    }
}
