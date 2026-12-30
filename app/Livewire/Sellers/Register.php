<?php

namespace App\Livewire\Sellers;

use App\Livewire\Sellers\Company\Index as CompanyIndex;
use App\Models\User;
use App\Rules\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Public seller sign-up: the person's account only. It signs them in and
 * sends them to {@see CompanyIndex}, the one panel page open to them until
 * their company is approved.
 */
class Register extends Component
{
    private const MIN_FILL_SECONDS = 3;

    public string $firstName = '';

    public string $surname = '';

    public string $email = '';

    /** The person's own number, matched later in Telegram. Never shown to buyers. */
    public string $mobile = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    /** The account's language (`users.locale`), also used for this session. */
    public string $locale = 'uz';

    /** Honeypot: hidden from people, so only bots fill it. */
    public string $website = '';

    #[Locked]
    public int $renderedAt = 0;

    public function mount(): void
    {
        if ($user = Auth::user()) {
            $this->redirectRoute($user->isAdmin() ? 'admin.categories.index' : 'seller.company', navigate: false);

            return;
        }

        $this->locale = app()->getLocale();
        $this->renderedAt = now()->getTimestamp();
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:70'],
            'surname' => ['required', 'string', 'max:70'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'mobile' => ['required', 'string', 'max:30', new PhoneNumber],
            'password' => ['required', 'string', 'min:8', 'same:passwordConfirmation'],
            'passwordConfirmation' => ['required', 'string'],
            'locale' => ['required', 'string', Rule::in(config('ribbon.user_locales'))],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'firstName.required' => __('sellers.validation.first_name_required'),
            'surname.required' => __('sellers.validation.surname_required'),
            'email.required' => __('sellers.validation.email_required'),
            'email.email' => __('sellers.validation.email_invalid'),
            'email.unique' => __('sellers.validation.email_unique'),
            'mobile.required' => __('sellers.validation.mobile_required'),
            'password.required' => __('sellers.validation.password_required'),
            'password.min' => __('sellers.validation.password_min'),
            'password.same' => __('sellers.validation.password_mismatch'),
            'passwordConfirmation.required' => __('sellers.validation.password_required'),
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'firstName' => __('sellers.first_name_label'),
            'surname' => __('sellers.surname_label'),
            'email' => __('sellers.email_label'),
            'mobile' => __('sellers.mobile_label'),
            'password' => __('sellers.password_label'),
            'passwordConfirmation' => __('sellers.confirm_password_label'),
            'locale' => __('sellers.language_label'),
        ];
    }

    public function register(): void
    {
        abort_if(Auth::check(), 403);

        if ($this->website !== '') {
            $this->redirect(url('/'));

            return;
        }

        $this->validate();

        // A person who is this fast (autofill) just presses the button again.
        if (now()->getTimestamp() - $this->renderedAt < self::MIN_FILL_SECONDS) {
            $this->addError('email', __('sellers.try_again'));

            return;
        }

        // Anti-spam: max 3 new accounts per IP per hour.
        $throttleKey = 'seller-register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $this->addError('email', __('sellers.throttled'));

            return;
        }

        RateLimiter::hit($throttleKey, 3600);

        $user = User::create([
            'name' => trim($this->firstName).' '.trim($this->surname),
            'email' => $this->email,
            'mobile' => PhoneNumber::normalize($this->mobile),
            'password' => $this->password,
            'locale' => $this->locale,
        ]);

        Auth::login($user);
        session()->regenerate();
        session()->put('locale', $this->locale);

        $this->redirectRoute('seller.company', navigate: false);
    }

    public function render()
    {
        return view('livewire.sellers.register')->layout('layouts.public', [
            'title' => __('storefront.nav.become_seller'),
        ]);
    }
}
