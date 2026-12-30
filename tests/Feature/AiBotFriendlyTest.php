<?php

namespace Tests\Feature;

use App\Livewire\Admin\Seo\Show as Seo;
use App\Models\AiBotVisit;
use App\Models\Article;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use App\Support\AiBots;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** robots.txt, llms.txt and the count of AI bot visits. */
class AiBotFriendlyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function all(string $text): array
    {
        return array_fill_keys(config('ribbon.locales'), $text);
    }

    public function test_robots_txt_welcomes_ai_bots_and_names_the_sitemap(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));

        $body = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        foreach (['GPTBot', 'OAI-SearchBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\n", $body);
        }
        $this->assertStringContainsString("Allow: /\nDisallow: /admin\nDisallow: /seller/\n", $body);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $body);
        // The public company pages are not caught by the dashboard rule.
        $this->assertStringNotContainsString('Disallow: /sellers', $body);
    }

    public function test_llms_txt_lists_what_is_public_and_nothing_else(): void
    {
        Category::create(['name' => $this->all('Label printers'), 'slug' => $this->all('label-printers'), 'is_active' => true, 'requires_subscription' => true]);
        Category::create(['name' => $this->all('Hidden things'), 'slug' => $this->all('hidden'), 'is_active' => false, 'requires_subscription' => true]);
        $article = fn (string $title, $at) => Article::create([
            'type' => 'article', 'title' => $this->all($title), 'slug' => $this->all(str($title)->slug()->toString()), 'excerpt' => $this->all('How to [choose] one'),
            'short_answer' => $this->all('S'), 'body' => $this->all('<p>B</p>'), 'faq' => $this->all(''), 'published_at' => $at,
        ]);
        $article('Wax or resin', now()->subDay());
        $article('Draft text', null);

        $body = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->getContent();

        $this->assertStringStartsWith("# Ribbon\n\n> ", $body);
        $this->assertStringContainsString('- [Label printers]('.url('/catalog/label-printers').'?lang=en): 0 products listed', $body);
        $this->assertStringContainsString('[Wax or resin]('.url('/articles/wax-or-resin').'?lang=en): How to choose one', $body);
        $this->assertStringNotContainsString('Hidden things', $body);
        $this->assertStringNotContainsString('Draft text', $body);
    }

    public function test_ai_bot_reads_are_counted_by_name_and_path_only(): void
    {
        $gpt = ['User-Agent' => 'Mozilla/5.0 AppleWebKit/537.36; compatible; GPTBot/1.2; +https://openai.com/gptbot'];

        $this->get('/?utm_source=x&q=secret', $gpt)->assertOk();
        $this->get('/', $gpt)->assertOk();
        $this->get('/llms.txt', ['User-Agent' => 'Mozilla/5.0 (compatible; ClaudeBot/1.0)'])->assertOk();
        // People, ordinary search engines and missing pages are not counted.
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605'])->assertOk();
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
        $this->get('/catalog/nothing-here', $gpt)->assertNotFound();

        $this->assertSame(2, AiBotVisit::count());
        $home = AiBotVisit::where('bot', 'GPTBot')->sole();
        $this->assertSame(['/', 2], [$home->path, $home->hits]);
        $this->assertSame('/llms.txt', AiBotVisit::where('bot', 'ClaudeBot')->sole()->path);
        $this->assertSame('Claude-SearchBot', AiBots::match('Claude-SearchBot/1.0'));

        // Old days are pruned.
        AiBotVisit::create(['bot' => 'GPTBot', 'path' => '/old', 'day' => now()->subDays(120)->toDateString(), 'hits' => 3, 'last_at' => now()->subDays(120)]);
        $this->artisan('model:prune', ['--model' => [AiBotVisit::class]]);
        $this->assertSame(0, AiBotVisit::where('path', '/old')->count());
    }

    public function test_the_super_admin_sees_the_bot_report(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        Livewire::actingAs($admin)->test(Seo::class)->assertSee(__('admin.aibots.empty'));

        AiBotVisit::record('PerplexityBot', '/catalog/label-printers');
        AiBotVisit::record('PerplexityBot', '/robots.txt');

        Livewire::actingAs($admin)->test(Seo::class)
            ->assertSee('PerplexityBot')->assertSee('/catalog/label-printers')
            ->assertSee(__('admin.aibots.purpose_search'))
            ->assertDontSee(__('admin.aibots.empty'));
    }
}
