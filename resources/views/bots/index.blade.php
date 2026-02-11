<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Мои боты</h2>
            <a href="{{ route('bots.create') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 transition">
                + Создать бота
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-lg">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-lg">{{ session('error') }}</div>
            @endif

            @if($bots->isEmpty())
                <div class="bg-white shadow-sm sm:rounded-lg p-6 text-center text-gray-500">
                    У вас пока нет ботов. <a href="{{ route('bots.create') }}" class="text-indigo-600 underline">Создайте первого!</a>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($bots as $bot)
                        <div class="bg-white shadow-sm sm:rounded-lg p-6">
                            <div class="flex justify-between items-start">
                                <div>
                                    <h3 class="text-lg font-semibold text-gray-900">{{ $bot->name }}</h3>
                                    <p class="text-sm text-gray-500 mt-1">{{ $bot->model }}</p>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $bot->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                    {{ $bot->is_active ? 'Активен' : 'Выключен' }}
                                </span>
                            </div>

                            @if($bot->system_prompt)
                                <p class="mt-3 text-sm text-gray-600 line-clamp-2">{{ Str::limit($bot->system_prompt, 100) }}</p>
                            @endif

                            <div class="mt-4 text-sm text-gray-500">
                                Диалогов: {{ $bot->conversations_count ?? $bot->conversations()->count() }}
                            </div>

                            <div class="mt-4 flex space-x-3">
                                <a href="{{ route('bots.show', $bot) }}" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">Открыть</a>
                                <a href="{{ route('bots.edit', $bot) }}" class="text-gray-600 hover:text-gray-800 text-sm font-medium">Настроить</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>