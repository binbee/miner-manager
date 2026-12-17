<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Change Pool') }}: {{ $miner->name }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="post" action="{{ route('miners.pool.update', $miner) }}" class="max-w-xl space-y-6">
                    @csrf
                    @method('patch')

                    <div>
                        <x-input-label for="pool_url" :value="__('Pool URL')" />
                        <x-text-input id="pool_url" name="pool_url" type="text" class="mt-1 block w-full font-mono" :value="old('pool_url', $miner->pool_url)" required autofocus maxlength="255" placeholder="stratum+tcp://pool.example.com:3333" />
                        <x-input-error class="mt-2" :messages="$errors->get('pool_url')" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                        <a href="{{ route('miners.index') }}" class="text-sm underline text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
