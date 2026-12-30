<?php

namespace Tests\Feature;

use App\Livewire\Admin\Sellers\Show as AdminSellerShow;
use App\Livewire\Auth\Login;
use App\Livewire\Sellers\Company\Index as CompanyIndex;
use App\Livewire\Sellers\Products\Create as ProductCreate;
use App\Livewire\Sellers\Profile\Index;
use App\Livewire\Sellers\Profile\Index as ProfileIndex;
use App\Livewire\Sellers\Register;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerRejection;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class SellerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Country $country;

    private Region $region;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        $name = fn (string $n) => ['uz' => $n, 'ru' => $n, 'en' => $n];
        $this->country = Country::create(['name' => $name('Uzbekistan')]);
        $this->region = Region::create(['country_id' => $this->country->id, 'name' => $name('Namangan viloyati')]);
        $this->city = City::create(['region_id' => $this->region->id, 'name' => $name('City')]);
        City::create(['region_id' => $this->region->id, 'name' => $name('Other city')]);
    }

    private function signUp(array $fields = [])
    {
        $form = Livewire::test(Register::class);
        $this->travel(10)->seconds();

        foreach ($fields + [
            'firstName' => 'Ali', 'surname' => 'Valiyev', 'email' => 'ali@example.test', 'mobile' => '90 123-45-67',
            'password' => 'password123', 'passwordConfirmation' => 'password123', 'locale' => 'ru',
        ] as $field => $value) {
            $form->set($field, $value);
        }

        return $form->call('register');
    }

    private function fakeRegistry(array $extra = []): void
    {
        config(['services.hippo' => ['url' => 'https://hippo.test/api', 'token' => 'secret', 'username' => null, 'password' => null]]);

        Http::fake(['hippo.test/*' => function (Request $request) use ($extra) {
            $inn = basename($request->url());

            return $inn === '399999999' ? Http::response([], 404) : Http::response($extra + [
                'inn' => $inn, 'short_name' => '"NEW CO" MCHJ', 'district_id' => '1417', 'address' => 'Yangi ko‘cha, 1-uy ',
                'director' => 'VALIYEV ALI', 'director_pinfl' => '30000000000000', 'account' => '20208000000000000001', 'vat_reg_code' => null,
            ]);
        }]);
    }

    private function fillCompany(User $user, string $inn = '300123456')
    {
        $this->fakeRegistry();

        return Livewire::actingAs($user)->test(CompanyIndex::class)
            ->set('inn', $inn)
            ->call('checkInn')->call('confirmCompany')
            ->set('cityId', $this->city->id)
            ->set('phone', '+998901234567');
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    public function test_sign_up_creates_the_account_and_signs_in(): void
    {
        $this->signUp()->assertHasNoErrors()->assertRedirect(route('seller.company'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Ali Valiyev', $user->name);
        $this->assertSame('ru', $user->locale);
        $this->assertSame('998901234567', $user->mobile);
        $this->assertNull($user->mobile_verified_at);
        $this->assertSame('ru', session('locale'));
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertSame(0, Seller::count());
    }

    public function test_sign_up_rejects_bad_input_and_bots(): void
    {
        $this->signUp(['firstName' => '', 'surname' => '', 'mobile' => 'abc', 'password' => 'short'])->assertHasErrors(['firstName', 'surname', 'mobile', 'password']);
        $this->signUp(['website' => 'http://spam.example'])->assertRedirect(url('/'));
        $this->assertSame(0, User::count());
        $this->assertGuest();

        User::factory()->create(['email' => 'ali@example.test']);
        $this->signUp()->assertHasErrors(['email']);
    }

    public function test_sign_up_is_limited_to_three_accounts_per_ip(): void
    {
        foreach (range(1, 3) as $i) {
            $this->signUp(['email' => "u{$i}@example.test"])->assertHasNoErrors();
            auth()->logout();
        }

        $this->signUp(['email' => 'u4@example.test'])->assertHasErrors(['email']);
        $this->assertSame(3, User::count());
    }

    public function test_only_the_company_page_is_open_before_approval(): void
    {
        $user = User::factory()->create();
        $closed = ['/seller/dashboard', '/seller/products', '/seller/products/create', '/seller/requests', '/seller/analytics', '/seller/employees', '/seller/profile'];

        $check = function () use ($user, $closed) {
            foreach ($closed as $url) {
                $this->actingAs($user)->get($url)->assertRedirect(route('seller.company'));
            }

            // Livewire actions are reachable without the route.
            Livewire::actingAs($user)->test(ProductCreate::class)->assertForbidden();
            Livewire::actingAs($user)->test(ProfileIndex::class)->assertForbidden();

            $this->actingAs($user)->get('/seller/company')->assertOk()->assertDontSee(route('seller.products.index'));
        };

        $check(); // no company yet

        $this->fillCompany($user)->call('submit')->assertHasNoErrors()->assertSee(__('sellers.company.pending'));
        $seller = Seller::sole();
        $this->assertTrue($user->isOwnerOf($seller));
        $check(); // pending

        $seller->refresh()->reject($this->superAdmin(), 'Wrong INN');
        $this->assertSame(0, Seller::count());
        $check(); // rejected: the application is deleted, the account stays

        $this->fillCompany($user)->call('submit')->assertHasNoErrors();
        $seller = Seller::sole();
        $seller->approve($this->superAdmin());
        $this->actingAs($user)->get('/seller/dashboard')->assertOk()->assertSee(route('seller.products.index'));
        $this->actingAs($user)->get('/seller/company')->assertRedirect(route('seller.dashboard'));
    }

    public function test_company_cannot_be_changed_while_pending_or_after_approval(): void
    {
        $user = User::factory()->create();
        // Forms left open in other tabs.
        [$openTab, $otherTab] = [$this->fillCompany($user), $this->fillCompany($user)];
        $this->fillCompany($user)->call('submit')->assertHasNoErrors();

        $openTab->call('submit')->assertForbidden();

        Seller::sole()->approve($this->superAdmin());
        $otherTab->call('submit')->assertForbidden();

        $this->assertSame('300123456', Seller::sole()->vat_number);
    }

    public function test_a_rejected_application_is_deleted_and_the_applicant_sees_the_reason_and_can_apply_again(): void
    {
        $user = User::factory()->create();
        $this->fillCompany($user)->call('submit');
        $admin = $this->superAdmin();
        $first = Seller::sole();

        Livewire::actingAs($admin)->test(AdminSellerShow::class, ['seller' => $first])
            ->call('openRejectForm')
            ->set('rejectReason', 'Not your company')
            ->call('reject')
            ->assertRedirect(route('admin.sellers.index'));

        // The company is gone, the account stays, and one line is kept.
        $this->assertSame(0, Seller::count());
        $this->assertNotNull($user->fresh());
        $kept = SellerRejection::sole();
        $this->assertSame(['300123456', $user->id, $admin->id, 'Not your company'], [$kept->vat_number, $kept->user_id, $kept->rejected_by, $kept->reason]);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Sellers\Index::class)->assertSee('Not your company');

        // The real owner can register the same INN at once.
        $this->fillCompany(User::factory()->create())->call('submit')->assertHasNoErrors();
        $this->assertSame('300123456', Seller::sole()->vat_number);

        // The applicant sees the reason and can enter another company.
        Livewire::actingAs($user)->test(CompanyIndex::class)
            ->assertSee('Not your company')
            ->assertSet('inn', '')
            ->set('inn', '301111111')
            ->call('checkInn')->call('confirmCompany')
            ->set('cityId', $this->city->id)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDontSee('Not your company');

        $this->assertSame(2, Seller::count());
    }

    public function test_login_sends_unapproved_sellers_to_the_company_page_but_not_suspended_ones(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $login = fn () => Livewire::test(Login::class)->set('email', $user->email)->set('password', 'password123')->call('login');

        $login()->assertRedirect(route('seller.company'));
        $this->fillCompany($user)->call('submit');
        auth()->logout();
        $login()->assertRedirect(route('seller.company'));
        auth()->logout();

        Seller::sole()->suspend($this->superAdmin(), 'Fraud');
        $login()->assertHasErrors(['email']);
        $this->assertGuest();

        $this->actingAs($user)->get('/seller/company')->assertRedirect(route('seller.dashboard'));
        $this->get('/seller/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_guests_and_staff_cannot_use_the_company_page(): void
    {
        $this->get('/seller/company')->assertRedirect(route('login'));
        $this->actingAs($this->superAdmin())->get('/seller/company')->assertForbidden();
    }

    public function test_an_inn_already_on_ribbon_shows_a_notice_and_nothing_from_the_register(): void
    {
        $this->fillCompany(User::factory()->create())->call('submit');
        $first = Seller::sole();
        Http::fake(); // from here on any register call would be recorded
        $this->fakeRegistry();

        $second = Livewire::actingAs(User::factory()->create())->test(CompanyIndex::class)
            ->set('inn', '300123456')
            ->call('checkInn')
            ->assertSet('innTakenNotice', true)
            ->assertSet('company', null)
            ->assertSee(__('sellers.company.inn_taken_title'))
            ->assertDontSee($first->name)
            ->call('closeInnNotice')
            ->assertDontSee(__('sellers.company.inn_taken_title'));

        Http::assertNothingSent();
        // The Send step stays closed.
        $second->call('submit')->assertForbidden();
        $this->assertSame(1, Seller::count());
    }

    public function test_a_rejected_company_does_not_block_its_inn_and_the_admin_is_warned(): void
    {
        $this->fillCompany(User::factory()->create())->call('submit');
        $first = Seller::sole();
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)->test(AdminSellerShow::class, ['seller' => $first])->assertDontSee(__('admin.sellers.duplicate_inn'));
        $first->forceFill(['status' => 'rejected', 'rejected_reason' => 'x'])->save();

        $this->fillCompany(User::factory()->create())->call('submit')->assertHasNoErrors();
        $this->assertSame(2, Seller::count());
        Livewire::actingAs($admin)->test(AdminSellerShow::class, ['seller' => $first])->assertSee(__('admin.sellers.duplicate_inn'));
    }

    public function test_company_details_come_from_the_register(): void
    {
        Storage::fake('public');

        $page = $this->fillCompany(User::factory()->create())
            ->assertHasNoErrors()
            ->assertSee('"NEW CO" MCHJ')
            ->assertSee('VALIYEV ALI')
            ->set('logo', UploadedFile::fake()->image('logo.png'))
            ->call('submit')
            ->assertHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Basic secret') && $r->url() === 'https://hippo.test/api/company/get/300123456');

        $seller = Seller::sole();
        $this->assertSame(
            ['"NEW CO" MCHJ', '300123456', 'VALIYEV ALI', 'Yangi ko‘cha, 1-uy', $this->region->id, $this->city->id, '+998901234567', 'pending'],
            [$seller->name, $seller->vat_number, $seller->director, $seller->address, $seller->region_id, $seller->city_id, $seller->phone, $seller->status],
        );
        Storage::disk('public')->assertExists($seller->logo_path);

        // Personal and bank numbers never reach the page.
        $this->assertStringNotContainsString('30000000000000', json_encode($page->snapshot));
    }

    public function test_the_form_opens_only_after_a_successful_check(): void
    {
        $this->fakeRegistry();
        $user = User::factory()->create();
        $page = fn () => Livewire::actingAs($user)->test(CompanyIndex::class);

        $page()->assertDontSeeHtml('id="field-phone"')->call('submit')->assertForbidden();

        foreach (['', '12345678', '1234567890', '12345abcd'] as $bad) {
            $page()->set('inn', $bad)->call('checkInn')->assertHasErrors(['inn'])->assertSet('company', null);
        }
        Http::assertNothingSent();

        $page()->set('inn', '399999999')->call('checkInn')->assertHasErrors(['inn' => __('sellers.company.inn_not_found')])->assertDontSeeHtml('id="field-phone"');
        // Found: the company is shown in a window first; the form opens only after "Yes, this is my company".
        $page()->set('inn', '300 123 456')->call('checkInn')->assertHasNoErrors()
            ->assertSee(__('sellers.company.confirm_title'))
            ->assertDontSeeHtml('id="field-phone"')
            ->call('submit')->assertForbidden();
        // "No": back to the INN step.
        $page()->set('inn', '300 123 456')->call('checkInn')->call('changeInn')
            ->assertSet('company', null)->assertDontSee(__('sellers.company.confirm_title'));
        $page()->set('inn', '300 123 456')->call('checkInn')->call('confirmCompany')
            ->assertDontSee(__('sellers.company.confirm_title'))->assertSeeHtml('id="field-phone"')
            ->call('submit')->assertHasErrors(['cityId'])->assertHasNoErrors(['phone'])
            ->call('changeInn')->assertDontSeeHtml('id="field-phone"');

        $this->assertSame(0, Seller::count());
    }

    public function test_register_problems_show_an_error_and_are_not_cached(): void
    {
        $page = Livewire::actingAs(User::factory()->create())->test(CompanyIndex::class)->set('inn', '300123456');

        $page->call('checkInn')->assertHasErrors(['inn' => __('sellers.company.registry_unavailable')]); // not configured

        config(['services.hippo' => ['url' => 'https://hippo.test/api', 'token' => 'secret', 'username' => null, 'password' => null]]);
        Http::fakeSequence('hippo.test/*')
            ->push([], 500)
            ->push(['inn' => '300123456', 'short_name' => 'BACK', 'district_id' => '1417']);

        $page->call('checkInn')->assertHasErrors(['inn' => __('sellers.company.registry_unavailable')]);
        $page->call('checkInn')->assertHasNoErrors()->assertSee('BACK');
    }

    public function test_an_unknown_region_is_chosen_by_the_seller(): void
    {
        $this->fakeRegistry(['district_id' => '9901']);

        Livewire::actingAs(User::factory()->create())->test(CompanyIndex::class)
            ->set('inn', '300123456')->call('checkInn')->call('confirmCompany')
            ->set('phone', '+998901234567')->call('submit')->assertHasErrors(['regionId', 'cityId'])
            ->set('regionId', $this->region->id)->set('cityId', $this->city->id)->call('submit')->assertHasNoErrors();

        $this->assertSame($this->region->id, Seller::sole()->region_id);
    }

    public function test_register_data_cannot_be_changed_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->fillCompany(User::factory()->create())->set('company.name', 'Fake');
    }

    public function test_inn_checks_are_limited(): void
    {
        $this->fakeRegistry();
        $page = Livewire::actingAs(User::factory()->create())->test(CompanyIndex::class);

        foreach (range(1, 10) as $i) {
            $page->set('inn', (string) (300000000 + $i))->call('checkInn')->assertHasNoErrors();
        }

        $page->set('inn', '300000011')->call('checkInn')->assertHasErrors(['inn' => __('sellers.company.too_many_checks')]);
    }

    public function test_the_yandex_map_link_is_optional_checked_and_cleaned(): void
    {
        $page = $this->fillCompany(User::factory()->create());

        foreach (['javascript:alert(1)', 'https://evil.test/maps/', 'https://yandex.uz.evil.test/maps/', 'https://evil.test/?https://yandex.uz/maps/', 'https://yandex.uz/search'] as $bad) {
            $page->set('mapUrl', $bad)->call('submit')->assertHasErrors('mapUrl');
        }

        $page->set('mapUrl', 'New Co, Tashkent https://yandex.uz/maps/-/CDabc123')->call('submit')->assertHasNoErrors()
            ->assertSeeHtml('href="https://yandex.uz/maps/-/CDabc123"');
        $this->assertSame('https://yandex.uz/maps/-/CDabc123', Seller::sole()->map_url);
    }

    public function test_the_owner_can_correct_a_wrong_inn_while_the_company_is_under_review(): void
    {
        $user = User::factory()->create();
        $this->fillCompany($user)->call('submit');
        $adminPage = Livewire::actingAs($this->superAdmin())->test(AdminSellerShow::class, ['seller' => Seller::sole()]);

        $page = Livewire::actingAs($user)->test(CompanyIndex::class)
            ->assertSee(__('sellers.company.correct_inn'))
            ->call('startCorrection')
            ->assertSet('inn', '300123456')
            ->set('inn', '399999999')->call('checkInn')->assertHasErrors('inn');
        $this->assertSame('300123456', Seller::sole()->vat_number); // nothing lost by a failed check

        $page->call('cancelCorrection')->assertSee('300123456')->call('checkInn')->assertForbidden();

        Livewire::actingAs($user)->test(CompanyIndex::class)
            ->call('startCorrection')->set('inn', '301111111')->call('checkInn')->call('confirmCompany')
            ->set('cityId', $this->city->id)->call('submit')->assertHasNoErrors()
            ->assertSet('correcting', false)->assertSee('301111111');

        $seller = Seller::sole();
        $this->assertSame(['301111111', 'pending'], [$seller->vat_number, $seller->status]);

        $openTab = Livewire::actingAs($user)->test(CompanyIndex::class);

        // Staff who had the old company open must look again before deciding.
        $this->actingAs($this->superAdmin());
        $adminPage = $adminPage->call('approve')->assertHasErrors('reviewedInn')->assertSee('301111111');
        $this->assertSame('pending', $seller->fresh()->status);
        $adminPage->call('approve')->assertHasNoErrors();
        $this->assertSame('approved', $seller->fresh()->status);

        // After approval the company is fixed.
        $this->actingAs($user);
        $openTab->call('startCorrection')->assertForbidden();
    }

    public function test_an_employee_cannot_correct_the_inn(): void
    {
        $this->fillCompany(User::factory()->create())->call('submit');
        $employee = Seller::sole()->addEmployee(['name' => 'E', 'email' => 'e@example.test', 'password' => 'password123']);

        Livewire::actingAs($employee)->test(CompanyIndex::class)
            ->assertDontSee(__('sellers.company.correct_inn'))->call('startCorrection')->assertForbidden();
    }

    public function test_region_and_address_can_be_changed_and_the_phone_left_empty(): void
    {
        $other = Region::create(['country_id' => $this->region->country_id, 'name' => array_fill_keys(config('ribbon.locales'), 'Other')]);
        $otherCity = City::create(['region_id' => $other->id, 'name' => array_fill_keys(config('ribbon.locales'), 'Other city')]);
        $user = User::factory()->create();

        $this->fillCompany($user)
            ->assertSet('regionId', $this->region->id) // suggested by the register
            ->set('regionId', $other->id)->set('cityId', $this->city->id)
            ->call('submit')->assertHasErrors('cityId') // a city of another region
            ->set('cityId', $otherCity->id)
            ->set('phone', 'abc')->call('submit')->assertHasErrors('phone')
            ->set('phone', '')->set('address', ' Shop 12, market ')
            ->call('submit')->assertHasNoErrors();

        $seller = Seller::sole();
        $this->assertSame([$other->id, $otherCity->id, 'Shop 12, market', ''], [$seller->region_id, $seller->city_id, $seller->address, $seller->phone]);

        // Checking the same INN again keeps what was entered.
        Livewire::actingAs($user)->test(CompanyIndex::class)->call('startCorrection')->call('checkInn')->call('confirmCompany')
            ->assertSet('regionId', $other->id)->assertSet('cityId', $otherCity->id)->assertSet('address', 'Shop 12, market');
    }

    public function test_vat_code_district_code_and_branches_are_saved_without_personal_numbers(): void
    {
        $branch = ['code' => '00001', 'name' => 'Shop', 'is_deleted' => false, 'director_pinfl' => '30000000000001', 'accountant_name' => 'Secret', 'account' => '2020', 'region_name' => 'Toshkent shahar', 'district_name' => 'Shayxontohur tumani', 'latitude' => '41.32', 'longitude' => '69.2', 'address' => 'Ko&#039;kcha 143'];
        $this->fakeRegistry(['vat_reg_code' => '326070094084', 'branches' => [$branch, ['is_deleted' => true, 'name' => 'Closed'] + $branch, ['latitude' => 'x', 'name' => 'No map'] + $branch]]);
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(CompanyIndex::class)->set('inn', '300123456')->call('checkInn')->call('confirmCompany')
            ->assertSee('326070094084')->set('cityId', $this->city->id)->call('submit')->assertHasNoErrors();

        $seller = Seller::sole();
        $this->assertSame(['326070094084', true, '1417'], [$seller->vat_reg_code, $seller->is_vat_payer, $seller->district_code]);
        $this->assertSame(['Shop', 'No map'], array_column($seller->branches, 'name'));
        $this->assertSame([41.32, null], array_column($seller->branches, 'lat'));
        $this->assertSame("Ko'kcha 143", $seller->branches[0]['address']);
        $this->assertStringNotContainsString('30000000000001', json_encode($seller->branches));
        $this->assertStringNotContainsString('Secret', json_encode($seller->branches));

        Livewire::actingAs($this->superAdmin())->test(AdminSellerShow::class, ['seller' => $seller])
            ->assertSee('Shayxontohur tumani')->assertSeeHtml('pt=69.2,41.32')->assertDontSee('Closed');

        // The register decides the VAT status, not the seller.
        $seller->approve($this->superAdmin());
        Livewire::actingAs($user)->test(Index::class)->assertSee('326070094084')
            ->set('vatPayer', 'no')->call('saveBusinessInfo')->assertHasNoErrors();
        $this->assertTrue($seller->fresh()->is_vat_payer);
    }

    public function test_a_company_without_a_vat_code_is_not_a_vat_payer(): void
    {
        $this->fillCompany(User::factory()->create())->call('submit');

        $this->assertFalse(Seller::sole()->is_vat_payer);
    }
}
