<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Панель управления</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-medium">Добро пожаловать, {{ auth()->user()->name }}!</h3>
                    <div class="mt-2 text-sm text-gray-600">
                        @if(auth()->user()->plan)
                            <p>Тариф: <strong>{{ auth()->user()->plan->name }}</strong></p>
                            <p>Ботов: <strong>{{ auth()->user()->bots()->count() }}</strong> / {{ auth()->user()->plan->max_bots }}</p>
                        @endif
                    </div>
                    <div class="mt-4">
                        <a href="{{ route('bots.index') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 transition">
                            Управление ботами →
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>