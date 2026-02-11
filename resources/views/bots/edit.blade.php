<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Настройки бота: {{ $bot->name }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <form method="POST" action="{{ route('bots.update', $bot) }}">
                    @csrf
                    @method('PUT')
                    @include('bots._form', ['bot' => $bot])

                    <!-- Active toggle -->
                    <div class="mt-4">
                        <label class="inline-flex items-center">
                            <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" {{ old('is_active', $bot->is_active) ? 'checked' : '' }}>
                            <span class="ml-2 text-sm text-gray-700">Бот активен</span>
                        </label>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <a href="{{ route('bots.show', $bot) }}" class="mr-3 inline-flex items-center px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Отмена</a>
                        <x-primary-button>Сохранить</x-primary-button>
                    </div>
                </form>
            </div>

            <!-- Удаление — отдельная форма вне основной -->
            <div class="mt-6 bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-red-600">Опасная зона</h3>
                <p class="mt-1 text-sm text-gray-500">Удаление бота необратимо. Все диалоги будут потеряны.</p>
                <form method="POST" action="{{ route('bots.destroy', $bot) }}" class="mt-4" onsubmit="return confirm('Удалить бота? Все диалоги будут потеряны.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center px-4 py-2 border border-red-300 rounded-md text-sm font-medium text-red-700 bg-white hover:bg-red-50">Удалить бота</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>