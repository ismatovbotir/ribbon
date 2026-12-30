<div class="px-6 py-6 sm:px-8 sm:py-8">
    <div class="mb-6">
        <h1 class="text-xl font-semibold text-text-primary">{{ __('sellers.register_title') }}</h1>
        <p class="mt-1 text-sm text-text-secondary">{{ __('sellers.register_subtitle') }}</p>
    </div>

    <form wire:submit="register" class="space-y-4" novalidate>
        {{-- Honeypot: hidden from humans and assistive tech, see Register::$website --}}
        <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
            <label>Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-field :label="__('sellers.first_name_label')" for="field-firstName" :required="true" :error="$errors->first('firstName')">
                <x-input id="field-firstName" type="text" autocomplete="given-name" wire:model="firstName" :error="$errors->has('firstName')" autofocus />
            </x-field>
            <x-field :label="__('sellers.surname_label')" for="field-surname" :required="true" :error="$errors->first('surname')">
                <x-input id="field-surname" type="text" autocomplete="family-name" wire:model="surname" :error="$errors->has('surname')" />
            </x-field>
        </div>

        <x-field :label="__('sellers.email_label')" for="field-email" :required="true" :error="$errors->first('email')">
            <x-input id="field-email" type="email" autocomplete="email" wire:model="email" :error="$errors->has('email')" placeholder="{{ __('sellers.email_placeholder') }}" />
        </x-field>

        <x-field :label="__('sellers.mobile_label')" for="field-mobile" :required="true" :hint="__('sellers.mobile_hint')" :error="$errors->first('mobile')">
            <x-input id="field-mobile" type="tel" autocomplete="tel" class="font-mono" wire:model="mobile" :error="$errors->has('mobile')" placeholder="{{ __('sellers.phone_placeholder') }}" />
        </x-field>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-field :label="__('sellers.password_label')" for="field-password" :required="true" :error="$errors->first('password')">
                <x-input id="field-password" type="password" autocomplete="new-password" wire:model="password" :error="$errors->has('password')" placeholder="{{ __('sellers.password_placeholder') }}" />
            </x-field>
            <x-field :label="__('sellers.confirm_password_label')" for="field-passwordConfirmation" :required="true" :error="$errors->first('passwordConfirmation')">
                <x-input id="field-passwordConfirmation" type="password" autocomplete="new-password" wire:model="passwordConfirmation" :error="$errors->has('passwordConfirmation')" />
            </x-field>
        </div>

        <x-field :label="__('sellers.language_label')" for="field-locale" :required="true" :error="$errors->first('locale')">
            <x-language-select id="field-locale" wire:model="locale" :error="$errors->has('locale')" />
        </x-field>

        <x-button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="register">
            {{ __('sellers.register_button') }}
        </x-button>
    </form>

    <p class="mt-5 text-center text-sm text-text-secondary">
        {{ __('sellers.have_account') }}
        <a href="{{ route('login') }}" class="font-medium text-accent-600 hover:underline">{{ __('auth.login.submit_button') }}</a>
    </p>
</div>
