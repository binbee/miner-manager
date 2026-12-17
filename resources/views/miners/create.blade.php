<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Add Miner') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="post" action="{{ route('miners.store') }}" class="max-w-xl space-y-6">
                    @csrf

                    <div>
                        <x-input-label for="name" :value="__('Name')" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name')" required autofocus maxlength="255" />
                        <x-input-error class="mt-2" :messages="$errors->get('name')" />
                    </div>

                    <div>
                        <x-input-label for="ip_address" :value="__('IP Address')" />
                        <x-text-input id="ip_address" name="ip_address" type="text" class="mt-1 block w-full font-mono" :value="old('ip_address')" required placeholder="192.168.1.50" />
                        <x-input-error class="mt-2" :messages="$errors->get('ip_address')" />
                    </div>

                    <div>
                        <x-input-label for="pool_url" :value="__('Pool URL')" />
                        <x-text-input id="pool_url" name="pool_url" type="text" class="mt-1 block w-full font-mono" :value="old('pool_url')" required maxlength="255" placeholder="stratum+tcp://pool.example.com:3333" />
                        <x-input-error class="mt-2" :messages="$errors->get('pool_url')" />
                    </div>

                    <div>
                        <x-input-label for="worker_name" :value="__('Worker Name')" />
                        <x-text-input id="worker_name" name="worker_name" type="text" class="mt-1 block w-full" :value="old('worker_name')" required maxlength="255" />
                        <x-input-error class="mt-2" :messages="$errors->get('worker_name')" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Add Miner') }}</x-primary-button>
                        <a href="{{ route('miners.index') }}" class="text-sm underline text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
