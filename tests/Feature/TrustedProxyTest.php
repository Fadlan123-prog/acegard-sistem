<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    private function ipSeenBy(string $remote): string
    {
        Route::get('/_ip', fn (Request $r) => $r->ip())->middleware('web');

        return $this->withServerVariables(['REMOTE_ADDR' => $remote])
            ->get('/_ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->getContent();
    }

    public function test_forwarded_header_is_ignored_without_trusted_proxies(): void
    {
        TrustProxies::flushState();
        $this->assertSame('198.51.100.1', $this->ipSeenBy('198.51.100.1'));
    }

    public function test_forwarded_header_is_used_only_from_a_trusted_proxy(): void
    {
        TrustProxies::at(['10.0.0.1']);

        $this->assertSame('203.0.113.9', $this->ipSeenBy('10.0.0.1'));
        $this->assertSame('198.51.100.1', $this->ipSeenBy('198.51.100.1'));

        TrustProxies::flushState();
    }
}
