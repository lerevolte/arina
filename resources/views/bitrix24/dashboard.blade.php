<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Битрикс24: {{ $connection->domain }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-lg">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-lg">{{ session('error') }}</div>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-6 mb-6">
                <h3 class="text-lg font-medium text-gray-900 mb-2">Подключение</h3>
                <div class="text-sm text-gray-600">
                    <p>Портал: <strong>{{ $connection->domain }}</strong></p>
                    <p>Статус: <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Подключён</span></p>
                </div>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Мои боты</h3>

                @if($bots->isEmpty())
                    <p class="text-gray-500">У вас нет ботов. <a href="{{ route('bots.create') }}" class="text-indigo-600 hover:underline">Создайте бота</a> сначала.</p>
                @else
                    <div class="space-y-4">
                        @foreach($bots as $bot)
                            @php
                                $bxChannel = $bot->channels->where('type', 'bitrix24')->first();
                                $isConnected = $bxChannel && $bxChannel->is_active;
                            @endphp
                            <div class="border rounded-lg p-4 {{ $isConnected ? 'border-green-200 bg-green-50' : 'border-gray-200' }}">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <h4 class="font-medium text-gray-900">{{ $bot->name }}</h4>
                                        <p class="text-sm text-gray-500">{{ $bot->model }} · {{ $bot->is_active ? 'Активен' : 'Выключен' }}</p>
                                        @if($bot->system_prompt)
                                            <p class="text-xs text-gray-400 mt-1">{{ Str::limit($bot->system_prompt, 80) }}</p>
                                        @endif
                                    </div>

                                    <div>
                                        @if($isConnected)
                                            <div class="text-right">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 mb-2">
                                                    Коннектор активен
                                                </span>
                                                <br>
                                                <code class="text-xs text-gray-500">{{ $bxChannel->credentials['connector_id'] ?? '' }}</code>
                                                <form method="POST" action="{{ route('bitrix24.connector.unregister', $bot) }}" class="mt-2" onsubmit="return confirm('Удалить коннектор?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="connection_id" value="{{ $connection->id }}">
                                                    <button type="submit" class="text-xs text-red-600 hover:underline">Удалить коннектор</button>
                                                </form>
                                            </div>
                                        @else
                                            <form method="POST" action="{{ route('bitrix24.connector.register', $bot) }}">
                                                @csrf
                                                <input type="hidden" name="connection_id" value="{{ $connection->id }}">
                                                <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md text-sm font-medium text-white hover:bg-indigo-700 transition">
                                                    Зарегистрировать коннектор
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>

                                @if($isConnected)
                                    <div class="mt-3 p-3 bg-white rounded border border-green-200">
                                        <p class="text-xs text-gray-600">
                                            <strong>Следующий шаг:</strong> В Битрикс24 → Контакт-центр → Открытые линии → выберите линию → подключите коннектор «{{ $bot->name }}»
                                        </p>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>