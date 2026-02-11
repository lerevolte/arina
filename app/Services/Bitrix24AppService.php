<?php

namespace App\Services;

use App\Models\Bot;
use App\Models\Channel;
use App\Models\Bitrix24Connection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Bitrix24AppService
{
    private string $clientId;
    private string $clientSecret;

    public function __construct()
    {
        $this->clientId = config('services.bitrix24.client_id');
        $this->clientSecret = config('services.bitrix24.client_secret');
    }

    /**
     * API вызов через AUTH_ID (контекст приложения)
     */
    public function apiCall(Bitrix24Connection $connection, string $method, array $params = []): array
    {
        $url = "https://{$connection->domain}/rest/{$method}";

        $response = Http::post($url, array_merge($params, [
            'auth' => $connection->access_token,
        ]));

        $result = $response->json();

        if (isset($result['error'])) {
            // Если токен протух — пробуем обновить
            if ($result['error'] === 'expired_token' && $connection->refresh_token) {
                $connection = $this->refreshToken($connection);

                $response = Http::post($url, array_merge($params, [
                    'auth' => $connection->access_token,
                ]));
                $result = $response->json();

                if (isset($result['error'])) {
                    Log::error("Bitrix24 API error after refresh: {$method}", $result);
                    throw new \RuntimeException("Bitrix24: {$result['error']} - " . ($result['error_description'] ?? ''));
                }

                return $result;
            }

            Log::error("Bitrix24 API error: {$method}", $result);
            throw new \RuntimeException("Bitrix24: {$result['error']} - " . ($result['error_description'] ?? ''));
        }

        return $result;
    }

    /**
     * Обновить токен
     */
    public function refreshToken(Bitrix24Connection $connection): Bitrix24Connection
    {
        $response = Http::get('https://oauth.bitrix.info/oauth/token/', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $connection->refresh_token,
        ]);

        if ($response->failed()) {
            throw new \RuntimeException('Ошибка обновления токена Bitrix24');
        }

        $data = $response->json();

        $connection->update([
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'],
            'token_expires_at' => now()->addSeconds($data['expires_in'] ?? 3600),
        ]);

        return $connection->fresh();
    }

    /**
     * Обновить AUTH_ID (при каждом открытии приложения Битрикс передаёт свежий)
     */
    public function updateAuthTokens(Bitrix24Connection $connection, string $authId, ?string $refreshId = null): Bitrix24Connection
    {
        $data = ['access_token' => $authId];

        if ($refreshId) {
            $data['refresh_token'] = $refreshId;
        }

        $data['token_expires_at'] = now()->addHour();

        $connection->update($data);
        return $connection->fresh();
    }

    public function registerConnector(Bitrix24Connection $connection, Bot $bot): array
    {
        $connectorId = 'aibot_' . $bot->id;
        $activateUrl = route('bitrix24.activate-connector');

        $icon = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" rx="20" fill="#4F46E5"/><text x="50" y="65" font-size="50" text-anchor="middle" fill="white" font-family="Arial">🤖</text></svg>');

        try {
            $result = $this->apiCall($connection, 'imconnector.register', [
                'ID' => $connectorId,
                'NAME' => $bot->name,
                'ICON' => [
                    'DATA_IMAGE' => $icon,
                ],
                'PLACEMENT_HANDLER' => $activateUrl,
            ]);

            Log::info('Connector register result', ['result' => $result, 'connector_id' => $connectorId]);

            $this->registerEventHandlers($connection);

            // Регистрируем imbot
            $imbotResult = $this->registerImBot($connection, $bot);
            $imbotId = $imbotResult['imbot_id'] ?? null;

            // Создаём канал в БД
            $channel = Channel::updateOrCreate(
                ['bot_id' => $bot->id, 'type' => 'bitrix24'],
                [
                    'credentials' => [
                        'connection_id' => $connection->id,
                        'connector_id' => $connectorId,
                        'domain' => $connection->domain,
                        'member_id' => $connection->member_id,
                        'imbot_id' => $imbotId,
                    ],
                    'is_active' => true,
                ]
            );

            return [
                'success' => true,
                'connector_id' => $connectorId,
                'channel_id' => $channel->id,
                'imbot_id' => $imbotId,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Удалить коннектор
     */
    public function unregisterConnector(Bitrix24Connection $connection, Bot $bot, int $lineId = 0): array
    {
        $connectorId = 'aibot_' . $bot->id;

        try {
            // Деактивируем коннектор (только если есть line_id)
            if ($lineId) {
                try {
                    $this->apiCall($connection, 'imconnector.activate', [
                        'CONNECTOR' => $connectorId,
                        'LINE' => $lineId,
                        'ACTIVE' => 0,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Deactivate connector failed', ['error' => $e->getMessage()]);
                }
            }

            // Удаляем коннектор
            try {
                $this->apiCall($connection, 'imconnector.unregister', [
                    'ID' => $connectorId,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Unregister connector failed', ['error' => $e->getMessage()]);
            }

            // Удаляем imbot
            $channel = $bot->channels()->where('type', 'bitrix24')->first();
            $imbotId = (int) ($channel->credentials['imbot_id'] ?? 0);
            if ($imbotId) {
                try {
                    $this->apiCall($connection, 'imbot.unregister', [
                        'BOT_ID' => $imbotId,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Unregister imbot failed', ['error' => $e->getMessage()]);
                }
            }

            // Деактивируем канал в БД
            if ($channel) {
                $channel->update(['is_active' => false]);
            }

            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Активировать коннектор для открытой линии
     */
    public function activateConnector(Bitrix24Connection $connection, Bot $bot, int $lineId, bool $active): array
    {
        $connectorId = 'aibot_' . $bot->id;

        try {
            $result = $this->apiCall($connection, 'imconnector.activate', [
                'CONNECTOR' => $connectorId,
                'LINE' => $lineId,
                'ACTIVE' => $active ? 1 : 0,
            ]);

            Log::info('imconnector.activate result', [
                'connector_id' => $connectorId,
                'line_id' => $lineId,
                'active' => $active,
                'result' => $result,
            ]);

            if ($active) {
                // Устанавливаем данные коннектора — как на другом сайте
                $this->apiCall($connection, 'imconnector.connector.data.set', [
                    'CONNECTOR' => $connectorId,
                    'LINE' => $lineId,
                    'DATA' => [
                        'id' => $connectorId,
                        'url_im' => config('app.url') . '/widget/' . $bot->id,
                        'url_handler' => url('/bitrix24/event-handler'),
                        'name' => $bot->name,
                        'desc' => $bot->name . ' AI Bot',
                    ],
                ]);

                Log::info('Connector data set', ['connector_id' => $connectorId]);

                // Привязываем событие к конкретному коннектору
                try {
                    $this->apiCall($connection, 'event.bind', [
                        'event' => 'ONIMCONNECTORMESSAGEADD',
                        'handler' => url('/bitrix24/event-handler'),
                        'connector' => $connectorId,
                    ]);
                    Log::info('Event bound to connector', ['connector_id' => $connectorId]);
                } catch (\Throwable $e) {
                    // Может быть уже привязан
                    Log::warning('Event bind warning', ['error' => $e->getMessage()]);
                }
            }

            return ['success' => true];
        } catch (\Throwable $e) {
            Log::error('imconnector.activate error', [
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Регистрация обработчиков событий
     */
    public function registerEventHandlers(Bitrix24Connection $connection): void
    {
        $handlerUrl = route('bitrix24.event-handler');

        $events = [
            'ONIMCONNECTORMESSAGEADD',
            'ONIMCONNECTORLINEDELETE',
        ];

        foreach ($events as $event) {
            try {
                $this->apiCall($connection, 'event.bind', [
                    'EVENT' => $event,
                    'HANDLER' => $handlerUrl,
                ]);
            } catch (\Throwable $e) {
                Log::warning("Failed to bind {$event}", ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Отправить сообщение через коннектор
     */
    public function sendConnectorMessage(Bitrix24Connection $connection, string $connectorId, string $chatId, string $text, string $userName = 'Бот', int $lineId = 0): void
    {
        $params = [
            'CONNECTOR' => $connectorId,
            'MESSAGES' => [
                [
                    'chat' => ['id' => $chatId],
                    'message' => ['text' => $text],
                    'user' => ['name' => $userName],
                ],
            ],
        ];

        if ($lineId) {
            $params['LINE'] = $lineId;
        }

        $this->apiCall($connection, 'imconnector.send.messages', $params);
    }

    /**
     * Получить зарегистрированные коннекторы
     */
    public function getRegisteredConnectors(Bitrix24Connection $connection): array
    {
        try {
            $result = $this->apiCall($connection, 'imconnector.list');
            return $result['result'] ?? [];
        } catch (\Throwable $e) {
            Log::warning('Failed to get connectors list', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * Отправить сообщение от клиента в Битрикс24 (через коннектор — создаёт диалог в открытой линии)
     */
    public function sendClientMessage(Bitrix24Connection $connection, string $connectorId, array $user, array $chat, string $text, int $lineId = 0): void
    {
        $params = [
            'CONNECTOR' => $connectorId,
            'MESSAGES' => [
                [
                    'user' => $user,
                    'chat' => $chat,
                    'message' => ['text' => $text],
                ],
            ],
        ];

        if ($lineId) {
            $params['LINE'] = $lineId;
        }

        $this->apiCall($connection, 'imconnector.send.messages', $params);
    }

    /**
     * Создать лид в Битрикс24
     */
    public function createLead(Bitrix24Connection $connection, array $data): ?int
    {
        try {
            $result = $this->apiCall($connection, 'crm.lead.add', [
                'fields' => [
                    'TITLE' => $data['title'] ?? 'Новый лид с сайта',
                    'NAME' => $data['name'] ?? '',
                    'EMAIL' => !empty($data['email']) ? [['VALUE' => $data['email'], 'VALUE_TYPE' => 'WORK']] : [],
                    'PHONE' => !empty($data['phone']) ? [['VALUE' => $data['phone'], 'VALUE_TYPE' => 'WORK']] : [],
                    'SOURCE_ID' => 'WEB',
                    'COMMENTS' => $data['comments'] ?? '',
                ],
            ]);

            return $result['result'] ?? null;
        } catch (\Throwable $e) {
            Log::error('Failed to create Bitrix24 lead', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Зарегистрировать imbot для открытых линий
     */
    public function registerImBot(Bitrix24Connection $connection, Bot $bot): array
    {
        $botCode = 'aibot_ol_' . $bot->id;

        // Удаляем старого
        try {
            $this->apiCall($connection, 'imbot.unregister', ['CODE' => $botCode]);
        } catch (\Throwable $e) {}

        try {
            $result = $this->apiCall($connection, 'imbot.register', [
                'CODE' => $botCode,
                'TYPE' => 'O',
                'OPENLINE' => 'Y',
                'EVENT_MESSAGE_ADD' => url('/bitrix24/bot-handler'),
                'EVENT_WELCOME_MESSAGE' => url('/bitrix24/bot-welcome'),
                'EVENT_BOT_DELETE' => url('/bitrix24/bot-delete'),
                'PROPERTIES' => [
                    'NAME' => $bot->name,
                    'COLOR' => 'AQUA',
                    'WORK_POSITION' => 'AI Ассистент',
                    'EMAIL' => 'bot@' . parse_url(config('app.url'), PHP_URL_HOST),
                ],
            ]);

            $imbotId = $result['result'] ?? null;

            Log::info('ImBot registered', [
                'imbot_id' => $imbotId,
                'bot_id' => $bot->id,
                'handler' => url('/bitrix24/bot-handler'),
            ]);

            return ['success' => true, 'imbot_id' => $imbotId];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Отправить сообщение от имени бота в чат открытой линии
     */
    public function sendBotMessage(Bitrix24Connection $connection, int $imbotId, string $chatId, string $text): array
    {
        try {
            $result = $this->apiCall($connection, 'imbot.message.add', [
                'BOT_ID' => $imbotId,
                'DIALOG_ID' => 'chat' . $chatId,
                'MESSAGE' => $text,
            ]);

            Log::info('Bot message sent', [
                'chat_id' => $chatId,
                'dialog_id' => 'chat' . $chatId,
                'imbot_id' => $imbotId,
                'message_id' => $result['result'] ?? null,
            ]);

            return ['success' => true, 'message_id' => $result['result'] ?? null];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Удалить imbot
     */
    public function unregisterImBot(Bitrix24Connection $connection, int $imbotId): array
    {
        try {
            $this->apiCall($connection, 'imbot.unregister', [
                'BOT_ID' => $imbotId,
            ]);
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Назначить бота на открытую линию
     */
    public function assignBotToLine(Bitrix24Connection $connection, int $imbotId, int $lineId): array
    {
        try {
            $result = $this->apiCall($connection, 'imopenlines.config.update', [
                'CONFIG_ID' => $lineId,
                'PARAMS' => [
                    'WELCOME_BOT_ENABLE' => 'Y',
                    'WELCOME_BOT_ID' => $imbotId,
                    'WELCOME_BOT_JOIN' => 'always',
                    'WELCOME_BOT_LEFT' => 'queue',
                    'WELCOME_BOT_TIME' => 0,
                ],
            ]);

            Log::info('Bot assigned to line', ['imbot_id' => $imbotId, 'line_id' => $lineId]);
            return ['success' => true];
        } catch (\Throwable $e) {
            Log::error('Failed to assign bot to line', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function confirmMessageDelivery(Bitrix24Connection $connection, string $connectorId, int $lineId, array $messageData): void
    {
        try {
            $this->apiCall($connection, 'imconnector.send.status.delivery', [
                'CONNECTOR' => $connectorId,
                'LINE' => $lineId,
                'MESSAGES' => [
                    [
                        'im' => $messageData['im'] ?? null,
                        'message' => [
                            'id' => [$messageData['message']['id'] ?? null],
                        ],
                        'chat' => [
                            'id' => $messageData['chat']['id'] ?? null,
                        ],
                    ],
                ],
            ]);

            Log::info('Message delivery confirmed', [
                'message_id' => $messageData['message']['id'] ?? null,
                'chat_id' => $messageData['chat']['id'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Delivery confirmation failed', ['error' => $e->getMessage()]);
        }
    }
}