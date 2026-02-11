<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\Channel;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramController extends Controller
{
    public function __construct(
        private ChatService $chatService
    ) {}

    /**
     * Webhook от Telegram
     * POST /api/telegram/webhook/{channelId}
     */
    public function webhook(Request $request, int $channelId): JsonResponse
    {
        Log::info('Telegram webhook received', [
            'channel_id' => $channelId,
            'payload' => $request->all(),
        ]);

        $channel = Channel::with('bot')
            ->where('id', $channelId)
            ->where('type', 'telegram')
            ->where('is_active', true)
            ->first();

        if (!$channel) {
            Log::error('Telegram channel not found', ['channel_id' => $channelId]);
            return response()->json(['ok' => true]);
        }

        $bot = $channel->bot;

        if (!$bot->is_active) {
            Log::info('Bot is not active', ['bot_id' => $bot->id]);
            return response()->json(['ok' => true]);
        }

        $update = $request->all();
        $message = $update['message'] ?? $update['edited_message'] ?? null;

        if (!$message) {
            Log::info('No message in update', ['update' => $update]);
            return response()->json(['ok' => true]);
        }

        $chatId = (string) $message['chat']['id'];
        $text = $message['text'] ?? '';
        $token = $channel->credentials['bot_token'] ?? '';
        $firstName = $message['from']['first_name'] ?? '';
        $lastName = $message['from']['last_name'] ?? '';
        $username = $message['from']['username'] ?? '';

        // Обработка медиа-файлов
        $mediaDescription = '';

        if (!empty($message['photo'])) {
            $photo = end($message['photo']);
            $fileUrl = self::getFileUrl($token, $photo['file_id']);
            $mediaDescription = '📷 [Фото]';
            if ($fileUrl) $mediaDescription .= "\n" . $fileUrl;
            if (!empty($message['caption'])) $mediaDescription .= "\n" . $message['caption'];
        }

        if (!empty($message['document'])) {
            $doc = $message['document'];
            $fileName = $doc['file_name'] ?? 'файл';
            $fileUrl = self::getFileUrl($token, $doc['file_id']);
            $mediaDescription = "📎 [{$fileName}]";
            if ($fileUrl) $mediaDescription .= "\n" . $fileUrl;
            if (!empty($message['caption'])) $mediaDescription .= "\n" . $message['caption'];
        }

        if (!empty($message['voice'])) {
            $fileUrl = self::getFileUrl($token, $message['voice']['file_id']);
            $mediaDescription = '🎤 [Голосовое сообщение]';
            if ($fileUrl) $mediaDescription .= "\n" . $fileUrl;
        }

        if (!empty($message['video'])) {
            $fileUrl = self::getFileUrl($token, $message['video']['file_id']);
            $mediaDescription = '🎬 [Видео]';
            if ($fileUrl) $mediaDescription .= "\n" . $fileUrl;
            if (!empty($message['caption'])) $mediaDescription .= "\n" . $message['caption'];
        }

        if (!empty($message['video_note'])) {
            $fileUrl = self::getFileUrl($token, $message['video_note']['file_id']);
            $mediaDescription = '🎬 [Видеосообщение]';
            if ($fileUrl) $mediaDescription .= "\n" . $fileUrl;
        }

        if (!empty($message['sticker'])) {
            $emoji = $message['sticker']['emoji'] ?? '🎭';
            $mediaDescription = "Стикер: {$emoji}";
        }

        if (!empty($message['location'])) {
            $lat = $message['location']['latitude'];
            $lon = $message['location']['longitude'];
            $mediaDescription = "📍 Геолокация: {$lat}, {$lon}";
        }

        if (!empty($message['contact'])) {
            $phone = $message['contact']['phone_number'] ?? '';
            $contactName = trim(($message['contact']['first_name'] ?? '') . ' ' . ($message['contact']['last_name'] ?? ''));
            $mediaDescription = "👤 Контакт: {$contactName} {$phone}";
        }

        // Собираем итоговый текст
        if ($mediaDescription) {
            $text = $mediaDescription;
        } elseif (empty($text)) {
            Log::info('No processable content in message', ['update' => $update]);
            return response()->json(['ok' => true]);
        }

        if ($text === '/start') {
            $text = 'Привет';
        }

        Log::info('Processing telegram message', [
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, 100),
            'from' => $username,
        ]);

        try {
            $conversation = $this->chatService->findOrCreateConversation(
                bot: $bot,
                channel: $channel,
                externalChatId: $chatId,
                clientData: [
                    'name' => trim("$firstName $lastName"),
                    'meta' => [
                        'telegram_username' => $username,
                        'telegram_chat_id' => $chatId,
                    ],
                ]
            );

            $response = $this->chatService->handleMessage($conversation, $text);

            Log::info('AI response', ['role' => $response->role, 'content' => mb_substr($response->content, 0, 100)]);

            if ($response->role === 'assistant' || $response->role === 'operator') {
                self::sendMessage($channel, $chatId, $response->content);
            }
        } catch (\Throwable $e) {
            Log::error('Telegram processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Отправить сообщение в Telegram
     */
    public static function sendMessage(Channel $channel, string $chatId, string $text): void
    {
        $token = $channel->credentials['bot_token'] ?? null;
        if (!$token) return;

        // Telegram лимит 4096 символов — разбиваем если нужно
        $chunks = str_split($text, 4000);

        foreach ($chunks as $chunk) {
            try {
                Http::post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $chunk,
                    'parse_mode' => 'Markdown',
                ]);
            } catch (\Throwable $e) {
                // Повтор без Markdown если ошибка парсинга
                try {
                    Http::post("https://api.telegram.org/bot{$token}/sendMessage", [
                        'chat_id' => $chatId,
                        'text' => $chunk,
                    ]);
                } catch (\Throwable $e2) {
                    Log::error('Telegram send error', [
                        'chat_id' => $chatId,
                        'error' => $e2->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Получить прямую ссылку на файл из Telegram
     */
    public static function getFileUrl(string $token, string $fileId): ?string
    {
        try {
            $response = Http::get("https://api.telegram.org/bot{$token}/getFile", [
                'file_id' => $fileId,
            ]);

            $data = $response->json();
            $filePath = $data['result']['file_path'] ?? null;

            if ($filePath) {
                return "https://api.telegram.org/file/bot{$token}/{$filePath}";
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to get Telegram file URL', [
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}