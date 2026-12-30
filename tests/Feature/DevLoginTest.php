<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class DevLoginTest extends TestCase
{
    use RefreshDatabase;

    private function enable(string $env = 'local', bool $flag = true): void
    {
        $this->app['env'] = $env;
        config(['ribbon.dev_login' => $flag]);
    }

    public function test_buttons_hidden_by_default(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('devLogin');
    }

    public function test_buttons_shown_when_local_and_flag_on(): void
    {
        $this->enable();

        Livewire::test(Login::class)->assertSee(__('auth.login.dev_heading'));
    }

    public function test_flag_alone_does_not_work_outside_local(): void
    {
        $this->enable('production');
        User::factory()->create(['email' => 'seller1@demo.ribbon.uz']);

        Livewire::test(Login::class)->call('devLogin', 'seller1@demo.ribbon.uz')->assertStatus(404);
        $this->assertGuest();
    }

    public function test_local_env_alone_does_not_work_without_flag(): void
    {
        $this->enable('local', false);
        User::factory()->create(['email' => 'seller1@demo.ribbon.uz']);

        Livewire::test(Login::class)->call('devLogin', 'seller1@demo.ribbon.uz')->assertStatus(404);
        $this->assertGuest();
    }

    public function test_email_outside_allowlist_is_refused(): void
    {
        $this->enable();
        User::factory()->create(['email' => 'real.customer@example.com']);

        Livewire::test(Login::class)->call('devLogin', 'real.customer@example.com')->assertStatus(404);
        $this->assertGuest();
    }

    public function test_missing_demo_account_shows_error(): void
    {
        $this->enable();

        Livewire::test(Login::class)->call('devLogin', 'seller1@demo.ribbon.uz')->assertHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_user_without_a_company_only_gets_the_company_page(): void
    {
        $this->enable();
        User::factory()->create(['email' => 'seller1@demo.ribbon.uz']);

        Livewire::test(Login::class)->call('devLogin', 'seller1@demo.ribbon.uz')->assertRedirect(route('seller.company'));
    }

    public function test_the_role_switcher_shows_and_works_only_in_local_development(): void
    {
        User::factory()->create(['email' => 'seller1@demo.ribbon.uz']);

        // Off by default: no widget, and the route does not exist for anyone.
        $this->get('/login')->assertOk()->assertDontSee('/dev/switch');
        $this->switchTo('seller1@demo.ribbon.uz')->assertNotFound();
        $this->assertGuest();

        $this->enable('production');
        $this->switchTo('seller1@demo.ribbon.uz')->assertNotFound();

        $this->enable();
        $this->get('/login')->assertOk()->assertSee('/dev/switch')->assertSee(__('auth.login.dev_buyer'));

        // Only the fixed demo accounts.
        User::factory()->create(['email' => 'real.customer@example.com']);
        $this->switchTo('real.customer@example.com')->assertNotFound();
        $this->assertGuest();

        $this->switchTo('seller1@demo.ribbon.uz')->assertRedirect();
        $this->assertSame('seller1@demo.ribbon.uz', auth()->user()->email);

        // Empty = the anonymous buyer.
        $this->switchTo('')->assertRedirect('/');
        $this->assertGuest();
    }

    /** Posts like the widget's form does, CSRF token included (the env is not "testing" here). */
    private function switchTo(string $email): TestResponse
    {
        return $this->withSession(['_token' => 'dev-token'])->post('/dev/switch', ['_token' => 'dev-token', 'email' => $email]);
    }
}
