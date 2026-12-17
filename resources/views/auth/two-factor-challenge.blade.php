<x-guest-layout>
    <div x-data="{ useRecoveryCode: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <div class="mb-4 text-sm text-gray-600">
            <p x-show="! useRecoveryCode">
                {{ __('Enter the 6-digit code from your authenticator app to finish logging in.') }}
            </p>
            <p x-cloak x-show="useRecoveryCode">
                {{ __('Enter one of your recovery codes. Each code works only once.') }}
            </p>
        </div>

        <form method="POST" action="{{ route('two-factor.challenge') }}">
            @csrf

            <div x-show="! useRecoveryCode">
                <x-input-label for="code" :value="__('Code')" />
                <x-text-input
                    id="code"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    autocomplete="one-time-code"
                    class="block mt-1 w-full font-mono tracking-widest"
                    x-bind:disabled="useRecoveryCode"
                    autofocus
                />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>

            <div x-cloak x-show="useRecoveryCode">
                <x-input-label for="recovery_code" :value="__('Recovery code')" />
                <x-text-input
                    id="recovery_code"
                    name="recovery_code"
                    type="text"
                    autocomplete="off"
                    class="block mt-1 w-full font-mono"
                    x-bind:disabled="! useRecoveryCode"
                />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <div class="flex items-center justify-between mt-4">
                <button
                    type="button"
                    class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                    x-on:click="useRecoveryCode = ! useRecoveryCode"
                    x-text="useRecoveryCode ? @js(__('Use an authenticator code')) : @js(__('Use a recovery code'))"
                ></button>

                <x-primary-button class="ms-3">
                    {{ __('Log in') }}
                </x-primary-button>
            </div>
        </form>
    </div>
</x-guest-layout>
