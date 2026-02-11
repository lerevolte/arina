<x-guest-layout>
    <form method="POST" action="{{ route('register') }}">
        @csrf

        <!-- Name -->
        <div>
            <x-input-label for="name" :value="__('Имя')" />
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email -->
        <div class="mt-4">
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Company -->
        <div class="mt-4">
            <x-input-label for="company_name" :value="__('Компания (необязательно)')" />
            <x-text-input id="company_name" class="block mt-1 w-full" type="text" name="company_name" :value="old('company_name')" autocomplete="organization" />
        </div>

        <!-- Plan Selection -->
        <div class="mt-4">
            <x-input-label :value="__('Тариф')" />
            <div class="mt-2 grid grid-cols-1 gap-3">
                @foreach($plans as $plan)
                    <label class="relative flex items-start p-4 border rounded-lg cursor-pointer hover:bg-gray-50 {{ old('plan_id') == $plan->id ? 'border-indigo-500 bg-indigo-50' : 'border-gray-300' }}">
                        <input type="radio" name="plan_id" value="{{ $plan->id }}"
                            class="mt-0.5 text-indigo-600 focus:ring-indigo-500"
                            {{ old('plan_id', $plans->first()->id) == $plan->id ? 'checked' : '' }}>
                        <div class="ml-3">
                            <span class="block text-sm font-medium text-gray-900">
                                {{ $plan->name }}
                                @if($plan->price > 0)
                                    — {{ number_format($plan->price, 0, ',', ' ') }} ₽/мес
                                @else
                                    — Бесплатно
                                @endif
                            </span>
                            <span class="block text-sm text-gray-500">
                                {{ $plan->description }}
                                · до {{ $plan->max_bots }} {{ trans_choice('бот|бота|ботов', $plan->max_bots) }}
                                · {{ number_format($plan->max_messages_per_month, 0, ',', ' ') }} сообщ./мес
                            </span>
                        </div>
                    </label>
                @endforeach
            </div>
            <x-input-error :messages="$errors->get('plan_id')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Пароль')" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Подтвердите пароль')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <a class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" href="{{ route('login') }}">
                {{ __('Уже зарегистрированы?') }}
            </a>

            <x-primary-button class="ms-4">
                {{ __('Зарегистрироваться') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>