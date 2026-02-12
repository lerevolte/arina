<?php

namespace App\Services;

use App\Models\Bitrix24Connection;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

class Bitrix24BridgeService
{
    public function __construct(
        private Bitrix24AppService $appService
    ) {}

    public function syncMessageToBitrix(Conversation $conversation, Message $message): void
    {
        if (!in_array($message->role, ['user', 'assistant'])) {
            return;
        }

        $bot = $conversation->bot;

        $bxChannel = $bot->channels()->where('type', 'bitrix24')->where('is_active', true)->first();
        if (!$bxChannel) return;

        $connectionId = $bxChannel->credentials['connection_id'] ?? null;
        $connectorId = $bxChannel->credentials['connector_id'] ?? null;
        $lineId = (int) ($bxChannel->credentials['line_id'] ?? 0);
        $imbotId = (int) ($bxChannel->credentials['imbot_id'] ?? 0);
        $connection = Bitrix24Connection::find($connectionId);

        if (!$connection || !$connectorId || !$lineId) return;

        $bxChatId = 'w' . $conversation->id;
        $bxUserId = 'u' . $conversation->id;
        $clientName = $conversation->client_name ?: 'Посетитель сайта';

        $meta = $conversation->client_meta ?? [];
        if (empty($meta['bx24_chat_id'])) {
            $meta['bx24_chat_id'] = $bxChatId;
            $conversation->update(['client_meta' => $meta]);
        }

        try {
            if ($message->role === 'user') {
                $messagePayload = $this->buildMessagePayload($message);
                Log::info('Sending to Bitrix24', [
                    'message_payload' => $messagePayload,
                    'bx_chat_id' => $bxChatId,
                    'connector_id' => $connectorId,
                ]);
                $result = $this->appService->apiCall($connection, 'imconnector.send.messages', [
                    'CONNECTOR' => $connectorId,
                    'LINE' => $lineId,
                    'MESSAGES' => [
                        [
                            'user' => [
                                'id' => $bxUserId,
                                'name' => $clientName,
                            ],
                            'chat' => [
                                'id' => $bxChatId,
                            ],
                            'message' => $messagePayload,
                        ],
                    ],
                ]);

                $resultData = $result['result']['DATA']['RESULT'][0] ?? [];
                $realChatId = $resultData['session']['CHAT_ID'] ?? null;
                $sessionId = $resultData['session']['ID'] ?? null;

                Log::info('Client message sent to Bitrix', [
                    'real_chat_id' => $realChatId,
                    'session_id' => $sessionId,
                ]);

                if ($realChatId) {
                    $meta = $conversation->client_meta ?? [];
                    $meta['bx24_real_chat_id'] = $realChatId;
                    $meta['bx24_session_id'] = $sessionId;
                    $conversation->update(['client_meta' => $meta]);
                }

                // Подтверждаем доставку сообщения клиента
                if ($realChatId) {
                    $this->confirmDelivery($connection, $connectorId, $lineId, $realChatId, $bxChatId, 'msg_' . $message->id);
                }

            } elseif ($message->role === 'assistant' && $imbotId) {
                $conversation->refresh();
                $meta = $conversation->client_meta ?? [];
                $realChatId = $meta['bx24_real_chat_id'] ?? null;

                if (!$realChatId) {
                    Log::warning('No real_chat_id for bot reply');
                    return;
                }

                // Отправляем через imbot.message.add
                $result = $this->appService->sendBotMessage(
                    $connection,
                    $imbotId,
                    $realChatId,
                    $message->content
                );

                if ($result['success']) {
                    $bxMessageId = $result['message_id'] ?? null;

                    Log::info('Bot reply sent to Bitrix', [
                        'chat_id' => $realChatId,
                        'imbot_id' => $imbotId,
                        'bx_message_id' => $bxMessageId,
                    ]);

                    // Подтверждаем доставку ответа бота
                    if ($bxMessageId) {
                        $this->confirmDelivery(
                            $connection,
                            $connectorId,
                            $lineId,
                            $realChatId,
                            $bxChatId,
                            'bot_msg_' . $message->id,
                            $bxMessageId
                        );
                    }
                }
            }

        } catch (\Throwable $e) {
            Log::error('Bitrix24 bridge sync error', [
                'error' => $e->getMessage(),
                'conversation_id' => $conversation->id,
                'message_role' => $message->role,
            ]);
        }
    }

    /**
     * Подтвердить доставку сообщения
     * 
     * @param string $imChatId - ID чата в Битрикс (im.chat_id)
     * @param string $ourChatId - наш ID чата (chat.id из send.messages)
     * @param string $ourMessageId - наш ID сообщения (message.id из send.messages)
     * @param int|null $imMessageId - ID сообщения в Битрикс (im.message_id)
     */
    private function confirmDelivery(
        Bitrix24Connection $connection,
        string $connectorId,
        int $lineId,
        string $imChatId,
        string $ourChatId,
        string $ourMessageId,
        ?int $imMessageId = null
    ): void {
        try {
            $messagePayload = [
                'im' => [
                    'chat_id' => $imChatId,
                ],
                'message' => [
                    'id' => [$ourMessageId],
                ],
                'chat' => [
                    'id' => $ourChatId,
                ],
            ];

            if ($imMessageId) {
                $messagePayload['im']['message_id'] = $imMessageId;
            }

            $result = $this->appService->apiCall($connection, 'imconnector.send.status.delivery', [
                'CONNECTOR' => $connectorId,
                'LINE' => $lineId,
                'MESSAGES' => [$messagePayload],
            ]);

            Log::info('Delivery confirmed', [
                'im_chat_id' => $imChatId,
                'im_message_id' => $imMessageId,
                'our_chat_id' => $ourChatId,
                'our_message_id' => $ourMessageId,
                'result' => $result['result'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Delivery confirmation failed', ['error' => $e->getMessage()]);
        }
    }


    private function buildMessagePayload(Message $message): array
    {
        $payload = [
            'id' => 'msg_' . $message->id,
            'text' => $message->content ?: '',
        ];

        $files = $this->formatFilesForBitrix($message);
        if (!empty($files)) {
            $payload['files'] = $files;
            // Убираем текст-заглушку с эмодзи
            if (str_starts_with($payload['text'], '📎 ') || str_starts_with($payload['text'], '📷 ')) {
                $payload['text'] = '';
            }
        }

        return $payload;
    }

    private function formatFilesForBitrix(Message $message): array
    {
        $files = $message->meta['files'] ?? [];
        if (empty($files)) return [];

        $result = [];
        foreach ($files as $file) {
            $result[] = [
                'url' => $file['url'] ?? '',
                'name' => $file['name'] ?? 'file',
            ];
        }
        return $result;
    }
}