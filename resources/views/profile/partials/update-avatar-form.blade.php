<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Profile Picture') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __('JPEG or PNG, up to 2 MB and 4000 × 4000 pixels.') }}
        </p>
    </header>

    <div class="mt-6 flex items-center gap-4">
        @if ($user->avatar_path)
            {{-- The "v" parameter changes with each upload so the browser fetches the new image. --}}
            <img
                src="{{ route('profile.avatar.show', ['v' => substr(hash('sha256', $user->avatar_path), 0, 12)]) }}"
                alt="{{ __('Your profile picture') }}"
                class="h-20 w-20 rounded-full object-cover bg-gray-100"
            >
        @else
            <div class="h-20 w-20 rounded-full bg-gray-200 flex items-center justify-center text-2xl font-semibold text-gray-500" aria-hidden="true">
                {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
            </div>
        @endif
    </div>

    <form method="post" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf

        <div>
            <x-input-label for="avatar" :value="__('New picture')" />
            <input
                id="avatar"
                name="avatar"
                type="file"
                accept="image/jpeg,image/png"
                required
                class="mt-1 block w-full text-sm text-gray-700 file:me-4 file:rounded-md file:border-0 file:bg-gray-800 file:px-4 file:py-2 file:text-xs file:font-semibold file:uppercase file:tracking-widest file:text-white hover:file:bg-gray-700"
            >
            <x-input-error class="mt-2" :messages="$errors->get('avatar')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Upload') }}</x-primary-button>

            @if (session('status') === 'avatar-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
