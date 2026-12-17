@inject('twoFactor', 'App\Services\TwoFactorAuthentication')

<section id="two-factor">
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Two-Factor Authentication') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __('Require a code from an authenticator app (such as Google Authenticator or 1Password) when you log in.') }}
        </p>
    </header>

    @if (session('status') === 'two-factor-disabled')
        <p class="mt-4 text-sm font-medium text-green-600">{{ __('Two-factor authentication has been turned off.') }}</p>
    @endif

    @if ($user->hasEnabledTwoFactorAuthentication())
        {{-- Enabled --}}
        <p class="mt-6 text-sm font-medium text-green-700">
            {{ __('Two-factor authentication is on.') }}
            <span class="font-normal text-gray-600">
                {{ trans_choice('{0} You have no recovery codes left.|{1} You have 1 recovery code left.|[2,*] You have :count recovery codes left.', count($user->two_factor_recovery_codes ?? [])) }}
            </span>
        </p>

        @if (session('two_factor_recovery_codes'))
            <div class="mt-4 rounded-md border border-amber-300 bg-amber-50 p-4">
                <p class="text-sm font-medium text-amber-900">
                    {{ __('Save these recovery codes somewhere safe now. They will not be shown again. Each one can be used once if you lose access to your authenticator app.') }}
                </p>
                <ul class="mt-3 grid grid-cols-1 gap-1 font-mono text-sm text-gray-900 sm:grid-cols-2">
                    @foreach (session('two_factor_recovery_codes') as $recoveryCode)
                        <li>{{ $recoveryCode }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="post" action="{{ route('two-factor.recovery-codes') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input-label for="two_factor_recovery_password" :value="__('Current password')" />
                <x-text-input id="two_factor_recovery_password" name="password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
                <x-input-error class="mt-2" :messages="$errors->twoFactorRecoveryCodes->get('password')" />
            </div>

            <x-secondary-button type="submit">{{ __('Regenerate recovery codes') }}</x-secondary-button>
            <p class="text-xs text-gray-500">{{ __('Your old recovery codes will stop working.') }}</p>
        </form>

        <form method="post" action="{{ route('two-factor.disable') }}" class="mt-6 space-y-4 border-t border-gray-100 pt-6">
            @csrf
            @method('delete')

            <div>
                <x-input-label for="two_factor_disable_password" :value="__('Current password')" />
                <x-text-input id="two_factor_disable_password" name="password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
                <x-input-error class="mt-2" :messages="$errors->twoFactorDisable->get('password')" />
            </div>

            <x-danger-button>{{ __('Disable 2FA') }}</x-danger-button>
        </form>
    @elseif ($user->two_factor_secret)
        {{-- Pending: secret created, waiting for the first valid code --}}
        <div class="mt-6 space-y-4">
            <p class="text-sm text-gray-700">
                {{ __('Scan this QR code with your authenticator app, or enter the key manually. Then type the 6-digit code it shows to turn 2FA on.') }}
            </p>

            <div class="inline-block rounded-md bg-white p-2 ring-1 ring-gray-200">
                {{-- SVG generated on our server from the otpauth URL; no external QR service. --}}
                {!! $twoFactor->qrCodeSvg($user, $user->two_factor_secret) !!}
            </div>

            <div>
                <p class="text-sm text-gray-600">{{ __('Manual setup key') }}</p>
                <p class="mt-1 font-mono text-sm tracking-wider text-gray-900 break-all select-all">
                    {{ trim(chunk_split($user->two_factor_secret, 4, ' ')) }}
                </p>
            </div>

            <form method="post" action="{{ route('two-factor.confirm') }}" class="space-y-4">
                @csrf

                <div>
                    <x-input-label for="two_factor_code" :value="__('Code')" />
                    <x-text-input id="two_factor_code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" class="mt-1 block w-full font-mono tracking-widest" required />
                    <x-input-error class="mt-2" :messages="$errors->twoFactorConfirm->get('code')" />
                </div>

                <x-primary-button>{{ __('Confirm and enable') }}</x-primary-button>
            </form>

            <form method="post" action="{{ route('two-factor.disable') }}" class="space-y-4 border-t border-gray-100 pt-4">
                @csrf
                @method('delete')

                <div>
                    <x-input-label for="two_factor_cancel_password" :value="__('Cancel setup (current password)')" />
                    <x-text-input id="two_factor_cancel_password" name="password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
                    <x-input-error class="mt-2" :messages="$errors->twoFactorDisable->get('password')" />
                </div>

                <x-secondary-button type="submit">{{ __('Cancel setup') }}</x-secondary-button>
            </form>
        </div>
    @else
        {{-- Off --}}
        <form method="post" action="{{ route('two-factor.enable') }}" class="mt-6">
            @csrf

            <x-primary-button>{{ __('Enable 2FA') }}</x-primary-button>
        </form>
    @endif
</section>
