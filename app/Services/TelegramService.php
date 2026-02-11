<?php

namespace App\Services;

use App\Models\Bot;
use App\Models\Channel;
use Illuminate\Support\Facades\Http;

class TelegramService
{
    /**
     * Подключить Telegram-бота к каналу
     */
    public function connect(Bot $bot, string $botToken): Channel
    {
        // Проверяем токен
        $response = Http::get("https://api.telegram.org/bot{$botToken}/getMe");

        if ($response->failed()) {
            throw new \RuntimeException('Неверный токен Telegram бота');
        }

        $tgBot = $response->json('result');

        // Создаём или обновляем канал
        $channel = Channel::updateOrCreate(
            ['bot_id' => $bot->id, 'type' => 'telegram'],
            [
                'credentials' => [
                    'bot_token' => $botToken,
                    'bot_username' => $tgBot['username'],
                    'bot_name' => $tgBot['first_name'],
                ],
                'is_active' => true,
            ]
        );

        // Устанавливаем webhook
        $webhookUrl = url("/api/telegram/webhook/{$channel->id}");

        $webhookResponse = Http::post("https://api.telegram.org/bot{$botToken}/setWebhook", [
            'url' => $webhookUrl,
            'allowed_updates' => ['message', 'edited_message'],
        ]);

        if ($webhookResponse->failed()) {
            throw new \RuntimeException('Не удалось установить webhook: ' . $webhookResponse->body());
        }

        return $channel;
    }

    /**
     * Отключить Telegram
     */
    public function disconnect(Channel $channel): void
    {
        $token = $channel->credentials['bot_token'] ?? null;

        if ($token) {
            Http::post("https://api.telegram.org/bot{$token}/deleteWebhook");
        }

        $channel->update(['is_active' => false]);
    }

    /**
     * Получить информацию о webhook
     */
    public function getWebhookInfo(Channel $channel): ?array
    {
        $token = $channel->credentials['bot_token'] ?? null;
        if (!$token) return null;

        $response = Http::get("https://api.telegram.org/bot{$token}/getWebhookInfo");
        return $response->json('result');
    }
}