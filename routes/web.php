<?php

use App\Http\Controllers\BotController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\Bitrix24AppController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// Виджет (публичные роуты)
Route::get('/widget/{botUuid}/script.js', [\App\Http\Controllers\WidgetController::class, 'script'])->name('widget.script');
Route::get('/widget/{botUuid}/iframe', [\App\Http\Controllers\WidgetController::class, 'iframe'])->name('widget.iframe');


// Битрикс24 приложение
// Битрикс24 приложение (всё в iframe, CSRF отключен через bootstrap/app.php)
Route::prefix('bitrix24')->middleware(['web'])->group(function () {
    Route::match(['GET', 'POST'], '/install', [Bitrix24AppController::class, 'install'])->name('bitrix24.install');
    Route::match(['GET', 'POST'], '/', [Bitrix24AppController::class, 'index'])->name('bitrix24.index');
    Route::post('/login', [Bitrix24AppController::class, 'login'])->name('bitrix24.login');
    Route::post('/register', [Bitrix24AppController::class, 'register'])->name('bitrix24.register');

    Route::post('/register-connector', [Bitrix24AppController::class, 'registerConnector'])->name('bitrix24.register-connector');
    Route::post('/unregister-connector', [Bitrix24AppController::class, 'unregisterConnector'])->name('bitrix24.unregister-connector');
    Route::post('/activate-connector', [Bitrix24AppController::class, 'activateConnector'])->name('bitrix24.activate-connector');
    Route::post('/event-handler', [Bitrix24AppController::class, 'eventHandler'])->name('bitrix24.event-handler');

    Route::post('/bot-handler', [Bitrix24AppController::class, 'botHandler'])->name('bitrix24.bot-handler');
    Route::post('/bot-welcome', [Bitrix24AppController::class, 'botWelcome'])->name('bitrix24.bot-welcome');
    Route::post('/bot-delete', [Bitrix24AppController::class, 'botDelete'])->name('bitrix24.bot-delete');
});


Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('bots', BotController::class);
    

    Route::get('/bots/{bot}/test', function (\App\Models\Bot $bot) {
        if ($bot->user_id !== auth()->id()) abort(403);
        return view('bots.test-chat', compact('bot'));
    })->name('bots.test');

    // Битрикс24 приложение
    Route::get('/bitrix24/dashboard', [Bitrix24AppController::class, 'dashboard'])->name('bitrix24.app.dashboard');
    Route::post('/bitrix24/bots/{bot}/register', [Bitrix24AppController::class, 'registerConnector'])->name('bitrix24.connector.register');
    Route::delete('/bitrix24/bots/{bot}/unregister', [Bitrix24AppController::class, 'unregisterConnector'])->name('bitrix24.connector.unregister');


    // Каналы
    Route::post('/bots/{bot}/channels/telegram', [ChannelController::class, 'connectTelegram'])->name('channels.telegram.connect');
    Route::delete('/bots/{bot}/channels/telegram', [ChannelController::class, 'disconnectTelegram'])->name('channels.telegram.disconnect');

});


require __DIR__.'/auth.php';