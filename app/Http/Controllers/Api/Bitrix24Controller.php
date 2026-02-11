<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bitrix24Connection;
use App\Models\Channel;
use App\Services\Bitrix24Service;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class Bitrix24Controller extends Controller
{
    public function __construct(
        private ChatService $chatService,
        private Bitrix24Service $bitrix24Service
    ) {}

    /**
     * Webhook событий от Битрикс24
     */
    public function webhook(Request $request, int $channelId): JsonResponse
    {
        Log::info('Bitrix24 webhook', [
            'channel_id' => $channelId,
            'event' => $request->input('event'),
            'data' => $request->input('data'),
        ]);

        $channel = Channel::with('bot')
            ->where('id', $channelId)
            ->where('type', 'bitrix24')
            ->where('is_active', true)
            ->first();

        if (!$channel) {
            return response()->json(['ok' => true]);
        }

        $event = $request->input('event');

        if ($event === 'ONIMCONNECTORMESSAGEADD') {
            $this->handleMessage($request, $channel);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Обработка входящих событий (альтернативный endpoint)
     */
    public function events(Request $request, int $connectionId): JsonResponse
    {
        Log::info('Bitrix24 event', [
            'connection_id' => $connectionId,
            'event' => $request->input('event'),
            'data' => $request->input('data'),
        ]);

        $event = $request->input('event');

        if ($event === 'ONIMCONNECTORMESSAGEADD') {
            $data = $request->input('data', []);
            $connectorId = $data['CONNECTOR'] ?? '';

            // Находим канал по connector_id
            $channel = Channel::with('bot')
                ->where('type', 'bitrix24')
                ->where('is_active', true)
                ->whereJsonContains('credentials->connector_id', $connectorId)
                ->first();

            if ($channel) {
                $this->handleMessage($request, $channel);
            }
        }

        return response()->json(['ok' => true]);
    }

    private function handleMessage(Request $request, Channel $channel): void
    {
        $bot = $channel->bot;
        if (!$bot->is_active) return;

        $data = $request->input('data', []);
        $messages = $data['MESSAGES'] ?? [$data];

        foreach ($messages as $messageData) {
            $chatId = (string) ($messageData['chat']['id'] ?? $messageData['CHAT_ID'] ?? $messageData['chat_id'] ?? '');
            $text = $messageData['message']['text'] ?? $messageData['MESSAGE'] ?? $messageData['message'] ?? '';
            $userName = $messageData['user']['name'] ?? $messageData['USER_NAME'] ?? $messageData['user_name'] ?? '';
            $userId = (string) ($messageData['user']['id'] ?? $messageData['USER_ID'] ?? $messageData['user_id'] ?? '');

            // Убираем HTML теги из сообщения
            $text = strip_tags($text);
            $text = trim($text);

            if (empty($chatId) || empty($text)) {
                Log::info('Bitrix24: skipped empty message', ['data' => $messageData]);
                continue;
            }

            Log::info('Bitrix24 processing message', [
                'chat_id' => $chatId,
                'text' => $text,
                'user' => $userName,
            ]);

            try {
                $conversation = $this->chatService->findOrCreateConversation(
                    bot: $bot,
                    channel: $channel,
                    externalChatId: 'bx24_' . $chatId,
                    clientData: [
                        'name' => $userName,
                        'meta' => [
                            'bitrix24_chat_id' => $chatId,
                            'bitrix24_user_id' => $userId,
                        ],
                    ]
                );

                $response = $this->chatService->handleMessage($conversation, $text);

                if ($response->role === 'assistant') {
                    $connectionId = $channel->credentials['connection_id'] ?? null;
                    $connection = Bitrix24Connection::find($connectionId);

                    if ($connection) {
                        $this->bitrix24Service->sendMessage($connection, $channel, $chatId, $response->content);
                    }
                }
            } catch (\Throwable $e) {
                Log::error('Bitrix24 processing error', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }
    }
}