<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use App\Models\Bot;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Message;

class ChatService
{
    private OpenAIService $openAI;

    public function __construct(OpenAIService $openAI)
    {
        $this->openAI = $openAI;
    }

    /**
     * Найти или создать диалог
     */
    public function findOrCreateConversation(
        Bot $bot,
        ?Channel $channel = null,
        ?string $externalChatId = null,
        array $clientData = []
    ): Conversation {
        $query = $bot->conversations()
            ->whereIn('status', ['active', 'operator']);

        if ($externalChatId && $channel) {
            $query->where('channel_id', $channel->id)
                  ->where('external_chat_id', $externalChatId);
        } elseif ($externalChatId) {
            $query->where('external_chat_id', $externalChatId);
        }

        $conversation = $query->first();

        if (!$conversation) {
            $conversation = $bot->conversations()->create([
                'channel_id' => $channel?->id,
                'external_chat_id' => $externalChatId,
                'client_name' => $clientData['name'] ?? null,
                'client_email' => $clientData['email'] ?? null,
                'client_meta' => $clientData['meta'] ?? null,
                'status' => 'active',
            ]);

            if ($bot->welcome_message) {
                $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $bot->welcome_message,
                ]);
                // НЕ синхронизируем welcome message в Битрикс
            }
        }

        return $conversation;
    }

    /**
     * Обработать входящее сообщение
     */
    public function handleMessage(Conversation $conversation, string $text, ?array $fileMeta = null): Message
    {
        $filesArray = $fileMeta ? [$fileMeta] : [];

        if ($conversation->status === 'operator') {
            $userMsg = $conversation->messages()->create([
                'role' => 'user',
                'content' => $text,
                'meta' => $fileMeta ? ['files' => $filesArray] : null,
            ]);
            $this->syncToBitrix($conversation, $userMsg);
            return $userMsg;
        }

        if (!$conversation->bot->is_active) {
            $userMsg = $conversation->messages()->create([
                'role' => 'user',
                'content' => $text,
                'meta' => $fileMeta ? ['files' => $filesArray] : null,
            ]);
            $this->syncToBitrix($conversation, $userMsg);
            return $userMsg;
        }

        $userMsg = $conversation->messages()->create([
            'role' => 'user',
            'content' => $text,
            'meta' => $fileMeta ? ['files' => $filesArray] : null,
        ]);

        $this->syncToBitrix($conversation, $userMsg);

        $assistantMsg = $this->openAI->chatWithoutSavingUser($conversation, $text);

        $this->syncToBitrix($conversation, $assistantMsg);

        return $assistantMsg;
    }

    /**
     * Получить историю сообщений
     */
    public function getMessages(Conversation $conversation, int $limit = 50): \Illuminate\Support\Collection
    {
        return $conversation->messages()
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get();
    }

    /**
     * Синхронизация в Битрикс24 (если подключён)
     */
    private function syncToBitrix(Conversation $conversation, Message $message): void
    {
        // Не синхронизируем если сообщение пришло ИЗ Битрикса (избегаем петли)
        $channelType = $conversation->channel?->type;
        if ($channelType === 'bitrix24') {
            return;
        }

        // Проверяем есть ли Битрикс канал у бота
        $bxChannel = $conversation->bot->channels()
            ->where('type', 'bitrix24')
            ->where('is_active', true)
            ->first();

        if (!$bxChannel) return;

        try {
            $bridge = app(Bitrix24BridgeService::class);
            $bridge->syncMessageToBitrix($conversation, $message);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Bitrix bridge error', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Доставить сообщение оператора клиенту через его канал
     */
    public function deliverOperatorMessage(Conversation $conversation, Message $message): void
    {
        $tgChannel = $conversation->channel;
        if ($tgChannel && $tgChannel->type === 'telegram') {
            $chatId = $conversation->external_chat_id;
            if (!$chatId) return;

            try {
                $token = $tgChannel->credentials['bot_token'] ?? null;
                if (!$token) return;

                $content = $message->content;
                $meta = $message->meta ?? [];
                $files = $meta['bitrix24_files'] ?? [];

                if (!empty($files)) {
                    // Отправляем каждый файл
                    foreach ($files as $file) {
                        $mime = $file['mime'] ?? '';
                        $fileUrl = $file['link'] ?? $file['downloadLink'] ?? '';
                        $fileName = $file['name'] ?? 'файл';
                        $caption = $fileName;

                        if (!$fileUrl) continue;

                        if (str_starts_with($mime, 'image/')) {
                            Http::post("https://api.telegram.org/bot{$token}/sendPhoto", [
                                'chat_id' => $chatId,
                                'photo' => $fileUrl,
                                'caption' => $caption,
                            ]);
                        } elseif (str_starts_with($mime, 'video/')) {
                            Http::post("https://api.telegram.org/bot{$token}/sendVideo", [
                                'chat_id' => $chatId,
                                'video' => $fileUrl,
                                'caption' => $caption,
                            ]);
                        } else {
                            Http::post("https://api.telegram.org/bot{$token}/sendDocument", [
                                'chat_id' => $chatId,
                                'document' => $fileUrl,
                                'caption' => $caption,
                            ]);
                        }

                        \Illuminate\Support\Facades\Log::info('File sent to Telegram', [
                            'chat_id' => $chatId,
                            'file' => $fileName,
                            'mime' => $mime,
                        ]);
                    }

                    // Если есть текст помимо файлов — отправим его тоже
                    $textOnly = trim(preg_replace('/📷|📎|🎬\s*\[.*?\](\n.*)?/u', '', $content));
                    if ($textOnly) {
                        \App\Http\Controllers\Api\TelegramController::sendMessage($tgChannel, $chatId, $textOnly);
                    }
                } else {
                    // Только текст
                    \App\Http\Controllers\Api\TelegramController::sendMessage($tgChannel, $chatId, $content);
                }

                \Illuminate\Support\Facades\Log::info('Operator message sent to Telegram', [
                    'conversation_id' => $conversation->id,
                    'chat_id' => $chatId,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send operator message to Telegram', [
                    'error' => $e->getMessage(),
                ]);
            }
            return;
        }
    }
}