<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('My Miners') }}
            </h2>

            <a href="{{ route('miners.create') }}" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                {{ __('Add Miner') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status') === 'miner-created')
                <p class="mb-4 font-medium text-sm text-green-600">{{ __('Miner added.') }}</p>
            @elseif (session('status') === 'pool-updated')
                <p class="mb-4 font-medium text-sm text-green-600">{{ __('Pool URL updated.') }}</p>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    @if ($miners->isEmpty())
                        <p class="text-gray-600">{{ __('You have no miners yet.') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead>
                                    <tr class="text-left text-gray-600">
                                        <th class="py-2 pe-4 font-medium">{{ __('Name') }}</th>
                                        <th class="py-2 pe-4 font-medium">{{ __('IP Address') }}</th>
                                        <th class="py-2 pe-4 font-medium">{{ __('Pool URL') }}</th>
                                        <th class="py-2 pe-4 font-medium">{{ __('Worker') }}</th>
                                        <th class="py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($miners as $miner)
                                        <tr>
                                            <td class="py-2 pe-4">{{ $miner->name }}</td>
                                            <td class="py-2 pe-4 font-mono">{{ $miner->ip_address }}</td>
                                            <td class="py-2 pe-4 font-mono break-all">{{ $miner->pool_url }}</td>
                                            <td class="py-2 pe-4">{{ $miner->worker_name }}</td>
                                            <td class="py-2 text-end whitespace-nowrap">
                                                <a href="{{ route('miners.pool.edit', $miner) }}" class="underline text-gray-600 hover:text-gray-900">
                                                    {{ __('Change pool') }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
