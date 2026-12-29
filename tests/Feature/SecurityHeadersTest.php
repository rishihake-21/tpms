<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers_and_a_nonce_csp(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotNull($response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('Strict-Transport-Security');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        // Every inline script on the page carries the nonce from the header, and no inline handlers remain.
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $m);
        $html = $response->getContent();
        $this->assertStringContainsString('nonce="' . $m[1] . '"', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\b(nonce|src)=)[^>]*>/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son(click|submit|change|load)=/i', $html);
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_each_request_gets_a_fresh_nonce(): void
    {
        $first = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->refreshApplication();
        $second = $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }
}
