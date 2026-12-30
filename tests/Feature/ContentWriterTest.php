<?php

namespace Tests\Feature;

use App\Livewire\Admin\Articles\Form as ArticleForm;
use App\Livewire\Admin\Pages\Form as PageForm;
use App\Livewire\Admin\Writer\Index as Writer;
use App\Models\Article;
use App\Models\ContentTask;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Services\Content\ContentWriter;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ContentWriterTest extends TestCase
{
    use RefreshDatabase;

    private FakeClaudeClient $claude;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        config(['services.anthropic.key' => 'key']);
        Setting::current()->update(['content_ai_enabled' => true, 'content_ai_monthly_usd' => 5]);

        $this->claude = new FakeClaudeClient;
        $this->app->when(ContentWriter::class)->needs(ClaudeClient::class)->give(fn () => $this->claude);
        $this->app->instance(ClaudeClient::class, $this->claude);
    }

    private function admin(string $role = 'super-admin'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    private function article(array $attributes = []): Article
    {
        $all = fn (string $text) => array_fill_keys(config('ribbon.locales'), $text);

        return Article::create($attributes + [
            'type' => 'article', 'title' => $all('Wax ribbons'), 'slug' => $all('wax-'.uniqid()), 'excerpt' => $all('E'), 'short_answer' => $all('S'),
            'body' => $all('<h2>What?</h2><p>Core is 25.4 mm.</p>'), 'faq' => array_fill_keys(config('ribbon.locales'), []), 'published_at' => now()->subDay(),
        ]);
    }

    private function fields(array $extra = []): array
    {
        return $extra + ['title' => 'T', 'excerpt' => 'E', 'short_answer' => 'S', 'body' => '<h2>H</h2><p>B</p>', 'faq' => [['q' => 'Q', 'a' => 'A']]];
    }

    private function work(): void
    {
        $this->artisan('content:write')->assertSuccessful();
    }

    public function test_a_new_article_is_translated_into_the_empty_languages_and_saved_only_by_hand(): void
    {
        $image = '<figure data-trix-attachment="{&quot;a&quot;:1}"><img src="/storage/a.png"></figure>';
        $this->claude
            ->push(FakeClaudeClient::json($this->fields(['title' => 'RU title', 'body' => '<p>До {{IMG1}} 300 dpi</p><script>alert(1)</script>'])))
            ->push(FakeClaudeClient::json($this->fields(['title' => 'EN title', 'body' => '<p>No image, 999 m</p>'])));

        $form = Livewire::actingAs($this->admin('moderator'))->test(ArticleForm::class)
            ->set('title.uz', 'UZ title')
            ->set('body.uz', "<p>300 dpi {$image}</p>")
            ->set('shortAnswer.uz', 'S')
            ->call('translateWithClaude')
            ->assertHasNoErrors()
            ->assertSee(__('admin.writer.status.queued'));

        $this->work();

        // Ready, but nothing changed yet.
        $form->call('$refresh')->assertSee(__('admin.writer.ready_translate'))->assertSet('title.ru', '')
            ->call('applyWriterTask')
            ->assertSet('title.ru', 'RU title')->assertSet('title.en', 'EN title')->assertSet('title.uz', 'UZ title')
            ->assertSet('writerNotes.numbers', ['999'])
            ->assertSet('editorVersion', 1);

        $this->assertStringContainsString('data-trix-attachment', $form->get('body.ru'));
        $this->assertStringNotContainsString('script', $form->get('body.ru'));
        $this->assertStringContainsString('/storage/a.png', $form->get('body.en')); // dropped by Claude, kept by us
        $this->assertStringNotContainsString('/storage/a.png', $this->claude->sentText());
        $this->assertSame(0, Article::count());

        $form->call('save')->assertHasNoErrors();
        $this->assertNull(Article::sole()->published_at);
    }

    public function test_filled_languages_are_kept_unless_asked(): void
    {
        $form = Livewire::actingAs($this->admin())->test(ArticleForm::class, ['article' => $this->article()])
            ->call('translateWithClaude')->assertHasErrors('writer');
        $this->assertSame(0, ContentTask::count());

        $form->set('writerOverwrite', true)->call('translateWithClaude')->assertHasNoErrors();
        $this->assertSame(['ru', 'en'], ContentTask::sole()->input['targets']);

        Livewire::actingAs($this->admin())->test(ArticleForm::class)->call('translateWithClaude')->assertHasErrors('writer'); // empty source
    }

    public function test_a_draft_uses_notes_and_site_and_its_gaps_block_publishing(): void
    {
        $this->article();
        $this->claude->push(FakeClaudeClient::json($this->fields(['title' => 'Draft', 'body' => '<p>Lasts [[CHECK: how long]] or 450 m</p>'])));

        Livewire::actingAs($this->admin())->test(Writer::class)
            ->set('topic', 'Resin')->set('notes', 'short')->call('writeDraft')->assertHasErrors('notes')
            ->set('notes', str_repeat('Resin ribbons resist chemicals. ', 3))->set('locale', 'en')
            ->call('writeDraft')->assertHasNoErrors();
        $this->work();

        $sent = $this->claude->sentText();
        $this->assertStringContainsString('Resin ribbons resist chemicals', $sent);
        $this->assertStringContainsString('Core is 25.4 mm.', $sent);

        $task = ContentTask::sole();
        $this->assertSame('ready', $task->status);
        $this->assertSame(['450'], $task->result['numbers']);

        $this->get(route('admin.articles.create', ['task' => $task->id]))->assertOk()->assertSee('Draft')->assertSee(__('admin.writer.gaps'));

        $all = fn (string $text) => array_fill_keys(config('ribbon.locales'), $text);
        Livewire::test(ArticleForm::class)
            ->set('title', $all('T'))->set('shortAnswer', $all('S'))->set('body', $all('<p>[[CHECK: how long]]</p>'))
            ->set('publishedAt', now()->format('Y-m-d\TH:i'))
            ->call('save')->assertHasErrors('publishedAt')
            ->set('publishedAt', null)->call('save')->assertHasNoErrors();
    }

    public function test_improving_shows_what_changed(): void
    {
        $article = $this->article();
        $this->claude->push(FakeClaudeClient::json($this->fields(['title' => 'Better', 'changes' => ['Shorter intro']])));

        $form = Livewire::actingAs($this->admin())->test(ArticleForm::class, ['article' => $article])->set('writerLocale', 'en')->call('improveWithClaude');
        $this->work();
        $form->call('applyWriterTask')->assertSet('title.en', 'Better')->assertSet('title.uz', 'Wax ribbons')->assertSee('Shorter intro');

        $this->assertSame('Wax ribbons', $article->fresh()->title['en']);
    }

    public function test_pages_can_be_translated(): void
    {
        $this->claude->push(FakeClaudeClient::json(['title' => 'RU', 'lead' => 'L', 'body' => '<p>B</p>', 'meta_description' => 'M']))
            ->push(FakeClaudeClient::json(['title' => 'EN', 'lead' => 'L', 'body' => '<p>B</p>', 'meta_description' => 'M']));

        $form = Livewire::actingAs($author = $this->admin())->test(PageForm::class)->set('title.uz', 'UZ')->set('body.uz', '<p>x</p>')->call('translateWithClaude');
        $this->work();
        $form->call('applyWriterTask')->assertSet('title.ru', 'RU')->assertSet('metaDescription.en', 'M');

        // Another person's unsaved page, and a page task in the article form, don't open.
        $id = ContentTask::sole()->id;
        $this->actingAs($author)->get(route('admin.pages.create', ['task' => $id]))->assertOk()->assertSee(__('admin.writer.applied'));
        $this->actingAs($this->admin())->get(route('admin.articles.create', ['task' => $id]))->assertOk()->assertDontSee(__('admin.writer.applied'));
        $this->actingAs($this->admin())->get(route('admin.pages.create', ['task' => $id]))->assertOk()->assertDontSee(__('admin.writer.applied'));
    }

    public function test_switch_limit_and_failures(): void
    {
        $writer = fn () => app(ContentWriter::class);
        $user = $this->admin();
        $input = ['locale' => 'en', 'target' => 'article'];

        foreach (['refusal' => 'refused', 'max_tokens' => 'too_long', 'schema_enforcement_failed' => 'invalid'] as $stop => $error) {
            $task = $writer()->queue('telegram', $user, $input, $this->article());
            $this->claude->push(FakeClaudeClient::text('{"text":"x"}', $stop));
            $this->work();
            $this->assertSame(['failed', $error], [$task->fresh()->status, $task->fresh()->error]);
        }
        $this->assertGreaterThan(0, $task->fresh()->cost_micros);

        Livewire::actingAs($user)->test(Writer::class)->assertSee(__('admin.writer.error.refused'))->call('retry', $task->id);
        $this->assertSame('queued', $task->fresh()->status);

        // Over the limit: a queued task is not run and nothing new is accepted.
        $task->update(['cost_micros' => 5_000_000]);
        $this->work();
        $this->assertSame('limit', $task->fresh()->error);
        Livewire::actingAs($user)->test(Writer::class)->set('topic', 'x')->set('notes', str_repeat('note ', 20))->call('writeDraft')->assertHasErrors('writer');

        Setting::current()->update(['content_ai_enabled' => false]);
        $this->assertSame('off', $writer()->blockedBy());
    }

    public function test_only_a_super_admin_posts_to_the_channel_once_and_after_confirming(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]])]);
        Setting::current()->update(['telegram_bot_token' => 'bot', 'telegram_channel_url' => 'https://t.me/ribbon_uz']);
        $article = $this->article();
        $this->claude->push(FakeClaudeClient::json(['text' => 'Post text']));

        $moderator = $this->admin('moderator');
        Livewire::actingAs($moderator)->test(Writer::class)->set('postArticleId', $article->id)->set('postLocale', 'en')->call('writePost')->assertHasNoErrors();
        $this->work();
        $id = ContentTask::sole()->id;

        Livewire::actingAs($moderator)->test(Writer::class)->call('editPost', $id)->set('postText', 'Edited')->call('savePost')->assertHasNoErrors()
            ->call('askToPublish')->assertForbidden();

        $super = $this->admin();
        Livewire::actingAs($super)->test(Writer::class)->call('editPost', $id)->call('publishPost')->assertForbidden();
        Http::assertNothingSent();

        Livewire::actingAs($super)->test(Writer::class)->call('editPost', $id)->assertSet('postText', 'Edited')
            ->call('askToPublish')->assertSee(__('admin.writer.confirm_post', ['channel' => '@ribbon_uz']))
            ->set('postText', 'Edited again')->call('publishPost')->assertForbidden(); // edited after confirming
        Http::assertNothingSent();

        Livewire::actingAs($super)->test(Writer::class)->call('editPost', $id)->call('askToPublish')->call('publishPost')->assertHasNoErrors();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['chat_id'] === '@ribbon_uz' && str_starts_with($r['text'], "Edited\n\nhttp") && str_contains($r['text'], 'utm_source=telegram'));

        $this->assertNotNull(ContentTask::sole()->published_at);
    }

    public function test_access(): void
    {
        $role = Role::create(['type' => 'admin', 'name' => 'Bot only', 'slug' => 'bot-only', 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::where('slug', 'bot.manage')->firstOrFail());
        $other = User::factory()->create();
        $other->roles()->attach($role);

        $this->actingAs($other)->get('/admin/writer')->assertForbidden();
        $this->actingAs($this->admin('moderator'))->get('/admin/writer')->assertOk()->assertDontSee(__('admin.writer.switch'));
        Livewire::test(Writer::class)->set('monthlyUsd', 400)->call('saveSettings')->assertForbidden();
        Livewire::actingAs($this->admin())->test(Writer::class)->set('monthlyUsd', 20)->call('saveSettings')->assertHasNoErrors();
        $this->assertSame(20, Setting::current()->content_ai_monthly_usd);
    }
}
