<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Support\LocaleUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A crawler has no session: the language must travel in every storefront link. */
class LocaleKeptInLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_links_of_a_russian_page_lead_to_russian_pages(): void
    {
        Category::create([
            'name' => ['uz' => 'Printerlar', 'ru' => 'Принтеры', 'en' => 'Printers'],
            'slug' => ['uz' => 'printerlar', 'ru' => 'printery', 'en' => 'printers'],
            'is_active' => true, 'requires_subscription' => true,
        ]);

        $html = $this->get('/?lang=ru')->assertOk()->getContent();

        $this->assertStringContainsString('/catalog/printery?lang=ru"', $html);
        $this->assertStringNotContainsString('/catalog/printery"', $html);
        // The language switch keeps its own targets, and files are not links to pages.
        $this->assertMatchesRegularExpression('/<a\b[^>]*href="[^"]*lang=uz"/', $html);
        $this->assertStringNotContainsString('lang=uz&amp;lang=ru', $html);
        $this->assertStringContainsString('href="/favicon.svg"', $html);

        // Following such a link with no cookies stays Russian.
        $this->flushSession();
        $this->get('/catalog/printery?lang=ru')->assertOk()->assertSee('<html lang="ru">', false)->assertSee('?lang=ru"', false);
    }

    public function test_default_language_pages_and_the_dashboards_are_left_alone(): void
    {
        Category::create([
            'name' => ['uz' => 'Printerlar', 'ru' => 'Принтеры', 'en' => 'Printers'],
            'slug' => ['uz' => 'printerlar', 'ru' => 'printery', 'en' => 'printers'],
            'is_active' => true, 'requires_subscription' => true,
        ]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('/catalog/printerlar"', $html);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*printerlar\?lang=/', $html);

        // Not HTML: untouched.
        $this->get('/robots.txt?lang=ru')->assertOk()->assertDontSee('lang=ru');
    }

    public function test_only_internal_page_links_are_changed(): void
    {
        $root = url('/');
        $html = implode("\n", [
            '<link rel="canonical" href="'.$root.'/about">',
            '<a class="x" href="/about">a</a>',
            '<a href="'.$root.'/search?q=wax&amp;page=2#top">b</a>',
            '<a href="'.$root.'">home</a>',
            '<a href="https://t.me/ribbon">c</a>',
            '<a href="//evil.example/about">d</a>',
            '<a href="/storage/docs/price.pdf">e</a>',
            '<a href="/seller/dashboard">f</a>',
            '<a href="/sellers/acme">g</a>',
            '<a href="/about?lang=en">h</a>',
            '<a href="#faq">i</a>',
            '<a href="tel:+998">j</a>',
        ]);

        $out = LocaleUrl::keepInHtml($html, 'ru');

        $this->assertStringContainsString('<link rel="canonical" href="'.$root.'/about">', $out);
        $this->assertStringContainsString('<a class="x" href="/about?lang=ru">', $out);
        $this->assertStringContainsString('href="'.$root.'/search?q=wax&amp;page=2&amp;lang=ru#top"', $out);
        $this->assertStringContainsString('<a href="'.$root.'/?lang=ru">home', $out);
        $this->assertStringContainsString('<a href="/sellers/acme?lang=ru">', $out);

        foreach (['https://t.me/ribbon"', '//evil.example/about"', 'price.pdf"', '/seller/dashboard"', '/about?lang=en"', '"#faq"', '"tel:+998"'] as $same) {
            $this->assertStringContainsString($same, $out);
        }

        $this->assertSame($html, LocaleUrl::keepInHtml($html, 'uz') === $html ? $html : 'changed');
    }
}
