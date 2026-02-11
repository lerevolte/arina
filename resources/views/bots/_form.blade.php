<!-- Name -->
<div>
    <x-input-label for="name" value="Имя бота" />
    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $bot?->name)" required placeholder="Например: Консультант магазина" />
    <x-input-error :messages="$errors->get('name')" class="mt-2" />
</div>

<!-- Model -->
<div class="mt-4">
    <x-input-label for="model" value="Модель AI" />
    <select id="model" name="model" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        @foreach($models as $value => $label)
            <option value="{{ $value }}" {{ old('model', $bot?->model ?? 'gpt-4.1-mini') === $value ? 'selected' : '' }}>
                {{ $label }}
            </option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('model')" class="mt-2" />
</div>

<!-- System Prompt -->
<div class="mt-4">
    <x-input-label for="system_prompt" value="Системный промпт" />
    <textarea id="system_prompt" name="system_prompt" rows="5" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="Ты — консультант интернет-магазина. Отвечай вежливо и помогай с выбором товаров...">{{ old('system_prompt', $bot?->system_prompt) }}</textarea>
    <p class="mt-1 text-sm text-gray-500">Инструкции для бота: как себя вести, что он знает, в каком стиле отвечать.</p>
    <x-input-error :messages="$errors->get('system_prompt')" class="mt-2" />
</div>

<!-- Welcome Message -->
<div class="mt-4">
    <x-input-label for="welcome_message" value="Приветственное сообщение" />
    <textarea id="welcome_message" name="welcome_message" rows="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="Здравствуйте! Я виртуальный консультант. Чем могу помочь?">{{ old('welcome_message', $bot?->welcome_message) }}</textarea>
    <x-input-error :messages="$errors->get('welcome_message')" class="mt-2" />
</div>

<!-- Temperature -->
<div class="mt-4">
    <x-input-label for="temperature" value="Температура (креативность)" />
    <div class="flex items-center mt-1">
        <input type="range" id="temperature" name="temperature" min="0" max="2" step="0.1" value="{{ old('temperature', $bot?->temperature ?? 0.7) }}" class="w-full" oninput="document.getElementById('temp_val').textContent = this.value">
        <span id="temp_val" class="ml-3 text-sm font-medium text-gray-700 w-8">{{ old('temperature', $bot?->temperature ?? 0.7) }}</span>
    </div>
    <p class="mt-1 text-sm text-gray-500">0 = строго по делу, 2 = максимально креативно</p>
    <x-input-error :messages="$errors->get('temperature')" class="mt-2" />
</div>

<!-- Max Tokens -->
<div class="mt-4">
    <x-input-label for="max_tokens" value="Макс. длина ответа (токены)" />
    <x-text-input id="max_tokens" name="max_tokens" type="number" class="mt-1 block w-full" :value="old('max_tokens', $bot?->max_tokens ?? 2048)" min="100" max="16000" />
    <p class="mt-1 text-sm text-gray-500">Рекомендуется 1024–4096. 1 токен ≈ 4 символа.</p>
    <x-input-error :messages="$errors->get('max_tokens')" class="mt-2" />
</div>