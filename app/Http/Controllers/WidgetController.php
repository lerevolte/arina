<?php

namespace App\Http\Controllers;

use App\Models\Bot;
use Illuminate\Http\Request;

class WidgetController extends Controller
{
    /**
     * JS-скрипт для встраивания (подключается через <script>)
     */
    public function script(string $botUuid)
    {
        $bot = Bot::where('uuid', $botUuid)->where('is_active', true)->firstOrFail();

        $config = json_encode([
            'botUuid' => $bot->uuid,
            'botName' => $bot->name,
            'welcomeMessage' => $bot->welcome_message,
            'apiBase' => url('/api/chat/' . $bot->uuid),
            'primaryColor' => $bot->settings['widget_color'] ?? '#4F46E5',
        ]);

        $js = view('widget.script', ['config' => $config])->render();

        return response($js)
            ->header('Content-Type', 'application/javascript')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * iframe страница чата
     */
    public function iframe(string $botUuid)
    {
        $bot = Bot::where('uuid', $botUuid)->where('is_active', true)->firstOrFail();
        return view('widget.iframe', compact('bot'));
    }
}