<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Создать бота</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <form method="POST" action="{{ route('bots.store') }}">
                    @csrf
                    @include('bots._form', ['bot' => null])

                    <div class="mt-6 flex justify-end">
                        <a href="{{ route('bots.index') }}" class="mr-3 inline-flex items-center px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Отмена</a>
                        <x-primary-button>Создать бота</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>