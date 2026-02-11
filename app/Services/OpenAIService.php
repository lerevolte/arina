<?php

namespace App\Services;

use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIService
{
    private string $apiKey;
    private string $baseUrl = 'https://api.openai.com/v1';

    public function __construct()
    {
        $this->apiKey = config('services.openai.api_key');
    }

    /**
     * Отправить сообщение и получить ответ от AI
     */
    public function chat(Conversation $conversation, string $userMessage): Message
    {
        $bot = $conversation->bot;

        // Сохраняем сообщение пользователя
        $userMsg = $conversation->messages()->create([
            'role' => 'user',
            'content' => $userMessage,
        ]);

        // Собираем историю сообщений для контекста
        $messages = $this->buildMessages($conversation);

        // Запрос к OpenAI
        $response = $this->sendRequest($bot, $messages);

        // Сохраняем ответ ассистента
        $assistantMsg = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $response['content'],
            'meta' => [
                'model' => $response['model'],
                'usage' => $response['usage'],
            ],
        ]);

        return $assistantMsg;
    }

    /**
     * Собрать массив сообщений для OpenAI API
     */
    private function buildMessages(Conversation $conversation): array
    {
        $bot = $conversation->bot;
        $messages = [];

        // Системный промпт
        if ($bot->system_prompt) {
            $messages[] = [
                'role' => 'system',
                'content' => $bot->system_prompt,
            ];
        }

        // История диалога (последние N сообщений для экономии токенов)
        $history = $conversation->messages()
            ->whereIn('role', ['user', 'assistant', 'operator'])
            ->orderBy('created_at', 'asc')
            ->get();

        // Ограничиваем историю (макс 50 сообщений)
        $history = $history->slice(-50);

        foreach ($history as $msg) {
            $role = $msg->role === 'operator' ? 'assistant' : $msg->role;
            $messages[] = [
                'role' => $role,
                'content' => $msg->content,
            ];
        }

        return $messages;
    }

    /**
     * Запрос к OpenAI API
     */
    private function sendRequest(Bot $bot, array $messages): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
        ])
        ->timeout(60)
        ->post("{$this->baseUrl}/chat/completions", [
            'model' => $bot->model,
            'messages' => $messages,
            'temperature' => $bot->temperature,
            'max_tokens' => $bot->max_tokens,
        ]);

        if ($response->failed()) {
            Log::error('OpenAI API error', [
                'status' => $response->status(),
                'body' => $response->body(),
                'bot_id' => $bot->id,
            ]);
            throw new \RuntimeException('Ошибка AI сервиса: ' . $response->status());
        }

        $data = $response->json();

        return [
            'content' => $data['choices'][0]['message']['content'] ?? '',
            'model' => $data['model'] ?? $bot->model,
            'usage' => $data['usage'] ?? [],
        ];
    }

    /**
     * Получить ответ AI без повторного сохранения user message
     */
    public function chatWithoutSavingUser(Conversation $conversation, string $userMessage): Message
    {
        $bot = $conversation->bot;

        // Собираем историю (user message уже в БД)
        $messages = $this->buildMessages($conversation);

        // Запрос к OpenAI
        $response = $this->sendRequest($bot, $messages);

        // Сохраняем только ответ ассистента
        $assistantMsg = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $response['content'],
            'meta' => [
                'model' => $response['model'],
                'usage' => $response['usage'],
            ],
        ]);

        return $assistantMsg;
    }
}