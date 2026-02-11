<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $bot->name }}</h2>
            <div class="flex space-x-3">
                <a href="{{ route('bots.test', $bot) }}" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md text-sm font-medium text-white hover:bg-green-700 transition">💬 Тест чата</a>
                <a href="{{ route('bots.edit', $bot) }}" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Настроить</a>
                <a href="{{ route('bots.index') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">← К списку</a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-lg">{{ session('success') }}</div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Настройки бота -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Настройки</h3>

                    <dl class="space-y-3 text-sm">
                        <div>
                            <dt class="text-gray-500">UUID</dt>
                            <dd class="font-mono text-xs mt-1 bg-gray-50 p-2 rounded break-all">{{ $bot->uuid }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Модель</dt>
                            <dd class="font-medium">{{ $bot->model }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Температура</dt>
                            <dd class="font-medium">{{ $bot->temperature }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Макс. токены</dt>
                            <dd class="font-medium">{{ $bot->max_tokens }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Статус</dt>
                            <dd>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $bot->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                    {{ $bot->is_active ? 'Активен' : 'Выключен' }}
                                </span>
                            </dd>
                        </div>
                    </dl>

                    @if($bot->system_prompt)
                        <div class="mt-4">
                            <h4 class="text-gray-500 text-sm">Системный промпт</h4>
                            <p class="mt-1 text-sm text-gray-700 bg-gray-50 p-3 rounded">{{ $bot->system_prompt }}</p>
                        </div>
                    @endif

                    @if($bot->welcome_message)
                        <div class="mt-4">
                            <h4 class="text-gray-500 text-sm">Приветственное сообщение</h4>
                            <p class="mt-1 text-sm text-gray-700 bg-gray-50 p-3 rounded">{{ $bot->welcome_message }}</p>
                        </div>
                    @endif
                </div>

                <!-- Каналы -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Каналы</h3>

                    <!-- Веб-виджет -->
                    <div class="mb-4 p-4 bg-gray-50 rounded-lg">
                        <h4 class="text-sm font-medium text-gray-700 mb-2">🌐 Веб-виджет</h4>
                        <p class="text-xs text-gray-500 mb-2">Вставьте код перед &lt;/body&gt;:</p>
                        <div class="relative">
                            <pre class="bg-gray-900 text-green-400 text-xs p-3 rounded overflow-x-auto"><code>&lt;script src="{{ route('widget.script', $bot->uuid) }}"&gt;&lt;/script&gt;</code></pre>
                            <button onclick="navigator.clipboard.writeText('<script src=\'{{ route('widget.script', $bot->uuid) }}\'><\/script>').then(() => this.textContent = '✓')" class="absolute top-2 right-2 text-xs bg-gray-700 text-white px-2 py-1 rounded hover:bg-gray-600">Копировать</button>
                        </div>
                    </div>

                    <!-- Telegram -->
                    @php
                        $tgChannel = $bot->channels->where('type', 'telegram')->first();
                    @endphp
                    <div class="mb-4 p-4 bg-gray-50 rounded-lg">
                        <h4 class="text-sm font-medium text-gray-700 mb-2">🤖 Telegram</h4>

                        @if($tgChannel && $tgChannel->is_active)
                            <div class="flex items-center justify-between">
                                <div>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Подключён</span>
                                    <span class="ml-2 text-sm text-gray-600">
                                        @<a href="https://t.me/{{ $tgChannel->credentials['bot_username'] }}" target="_blank" class="text-indigo-600 hover:underline">{{ $tgChannel->credentials['bot_username'] }}</a>
                                    </span>
                                </div>
                                <form method="POST" action="{{ route('channels.telegram.disconnect', $bot) }}" onsubmit="return confirm('Отключить Telegram?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-red-600 hover:underline">Отключить</button>
                                </form>
                            </div>
                        @else
                            <form method="POST" action="{{ route('channels.telegram.connect', $bot) }}">
                                @csrf
                                <div class="mb-2">
                                    <p class="text-xs text-gray-500 mb-2">
                                        1. Создайте бота через <a href="https://t.me/BotFather" target="_blank" class="text-indigo-600 hover:underline">@BotFather</a><br>
                                        2. Скопируйте токен и вставьте сюда:
                                    </p>
                                    <input type="text" name="bot_token" placeholder="123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11" required class="w-full text-sm border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @if($errors->has('bot_token'))
                                        <p class="text-xs text-red-500 mt-1">{{ $errors->first('bot_token') }}</p>
                                    @endif
                                </div>
                                <button type="submit" class="inline-flex items-center px-3 py-1.5 bg-blue-500 border border-transparent rounded-md text-xs font-medium text-white hover:bg-blue-600">Подключить</button>
                            </form>
                        @endif
                    </div>

                    <!-- Битрикс24 -->
                    @php
                        $bxChannel = $bot->channels->where('type', 'bitrix24')->first();
                    @endphp
                    <div class="mb-4 p-4 bg-gray-50 rounded-lg">
                        <h4 class="text-sm font-medium text-gray-700 mb-2">🏢 Битрикс24</h4>

                        @if($bxChannel && $bxChannel->is_active)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Подключён</span>
                            <span class="ml-2 text-sm text-gray-600">{{ $bxChannel->credentials['domain'] ?? '' }}</span>
                            <p class="text-xs text-gray-500 mt-1">Коннектор: <code class="bg-gray-200 px-1 rounded">{{ $bxChannel->credentials['connector_id'] ?? '' }}</code></p>
                        @else
                            <p class="text-xs text-gray-500 mb-2">Подключите через приложение Битрикс24:</p>
                            <p class="text-xs text-gray-500">Установите приложение в Битрикс24 → URL приложения: <code class="bg-gray-200 px-1 rounded text-xs">{{ route('bitrix24.install') }}</code></p>
                        @endif
                    </div>
                </div>

                <!-- Диалоги -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Последние диалоги</h3>
                    @if($bot->conversations->isEmpty())
                        <p class="text-sm text-gray-500">Диалогов пока нет.</p>
                    @else
                        <ul class="space-y-2">
                            @foreach($bot->conversations->take(10) as $conv)
                                <li class="text-sm p-2 bg-gray-50 rounded">
                                    <span class="font-medium">{{ $conv->client_name ?? 'Аноним' }}</span>
                                    <span class="text-gray-400 ml-2">{{ $conv->created_at->diffForHumans() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>