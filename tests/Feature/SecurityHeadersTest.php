<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_a_policy_without_inline_scripts(): void
    {
        $csp = $this->get('/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+'/", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        // Same-origin frames stay allowed: the QA harness depends on them.
        $this->assertStringContainsString("frame-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function test_inline_scripts_carry_the_requests_nonce(): void
    {
        config(['ribbon.seo.google_analytics_id' => 'G-TEST', 'ribbon.seo.yandex_metrica_id' => '123']);

        $response = $this->get('/')->assertOk();
        preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $match);

        preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*application\/ld\+json)[^>]*>/', $response->getContent(), $scripts);

        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$match[1].'"', $tag);
        }
    }

    public function test_hsts_is_only_sent_over_https_in_production(): void
    {
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    }
}
