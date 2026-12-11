<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\InstrumentController;
use App\Http\Controllers\Panel\CatalogController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\YandexAuthController;
use App\Support\PanelControls;
use Illuminate\Support\Facades\Route;

// Проверка доступности API.
Route::get('/ping', function () {
    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]);
});

// --- Авторизация (без токена) ---
// Частота ограничена (AppServiceProvider): перебор паролей и кодов, рассылка писем.
Route::prefix('auth')->group(function () {
    Route::post('/telegram', [AuthController::class, 'telegram'])->middleware('throttle:auth');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:codes');
    Route::post('/register/confirm', [AuthController::class, 'confirmRegistration'])->middleware('throttle:auth');
    Route::post('/register/resend', [AuthController::class, 'resendRegistrationCode'])->middleware('throttle:codes');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/yandex/start', [YandexAuthController::class, 'start'])->middleware('throttle:auth');
    Route::get('/yandex/callback', [YandexAuthController::class, 'callback'])->middleware('throttle:auth');
    Route::post('/yandex/exchange', [YandexAuthController::class, 'exchange'])->middleware('throttle:auth');
    Route::post('/recovery', [AuthController::class, 'requestRecovery'])->middleware('throttle:codes');
    Route::post('/recovery/check', [AuthController::class, 'checkRecoveryCode'])->middleware('throttle:auth');
    Route::post('/recovery/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');
});

// Уведомления Т-Кассы о платежах: подпись Token проверяется, статус перепроверяется запросом GetState.
Route::post('/tbank/webhook', [BillingController::class, 'webhook']);
// Возврат из страницы оплаты Т-Кассы: перенаправляет в приложение (karta://billing).
Route::get('/billing/card/return', [BillingController::class, 'return']);

// Публичные справочники (нужны и на экране входа).
Route::get('/statuses', [CatalogController::class, 'visibleStatuses']);
Route::get('/instruments/{instrument}/icon', [InstrumentController::class, 'icon'])->name('instrument.icon');
Route::get('/instruments', [InstrumentController::class, 'index']);
// Документы (пользовательское соглашение и др.): приложение открывает их ссылками внутри себя.
Route::get('/documents', [DocumentController::class, 'index']);

// Файлы отчётов — по временной подписанной ссылке (её выдаёт API подписчикам), без токена,
// чтобы открывать их в <img>/<iframe>. Фото чатов и пользователей — открыты.
Route::get('/reports/{report}/cover', [ReportController::class, 'cover'])->middleware('signed')->name('report.cover');
Route::get('/reports/{report}/html', [ReportController::class, 'html'])->middleware('signed')->name('report.html');
Route::get('/chats/{slug}/avatar', [ChatController::class, 'avatar']);
Route::get('/users/{user}/avatar', [UserController::class, 'avatar']);

// Файл вложения чата — по подписанной ссылке (её выдаёт API вместе с сообщением),
// чтобы открывать в <img>/<audio> и скачивать без заголовка авторизации.
Route::get('/chats/attachments/{attachment}', [ChatController::class, 'attachmentFile'])
    ->middleware('signed')
    ->name('chat.attachment');

// --- Требуют токен Sanctum ---
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/user', [AuthController::class, 'me']);

    // Профиль другого пользователя.
    Route::get('/users/{user}', [UserController::class, 'show']);

    // Отчёты / материалы (главная, аналитика, детальный отчёт).
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{report}', [ReportController::class, 'show']);

    // Профиль.
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:writes');
    Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar']);
    Route::put('/profile/instruments', [ProfileController::class, 'syncInstruments']);
    Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications']);

    // Привязка карты через Т-Кассу.
    Route::get('/billing/card', [BillingController::class, 'card']);
    Route::post('/billing/card/bind', [BillingController::class, 'bind'])->middleware('throttle:writes');
    Route::delete('/billing/card', [BillingController::class, 'unbind']);

    // Push-уведомления: регистрация FCM-токена устройства.
    Route::post('/devices', [DeviceController::class, 'store'])->middleware('throttle:writes');
    Route::delete('/devices', [DeviceController::class, 'destroy']);

    // Подписка.
    Route::get('/subscription', [SubscriptionController::class, 'show']);
    Route::put('/subscription', [SubscriptionController::class, 'update']);

    // Данные аккаунта.
    Route::put('/account/email', [AccountController::class, 'changeEmail'])->middleware('throttle:auth');
    Route::put('/account/phone', [AccountController::class, 'changePhone'])->middleware('throttle:auth');
    Route::put('/account/password', [AccountController::class, 'changePassword'])->middleware('throttle:auth');

    // Сообщество.
    Route::post('/reports/{report}/chat/join', [ChatController::class, 'joinReport']);
    Route::get('/chats', [ChatController::class, 'index']);
    Route::get('/chats/{slug}/messages', [ChatController::class, 'messages']);
    Route::post('/chats/{slug}/messages', [ChatController::class, 'send'])->middleware('throttle:writes');
    Route::post('/chats/{slug}/leave', [ChatController::class, 'leave']);
    Route::post('/chats/{slug}/read', [ChatController::class, 'markRead']);
    Route::delete('/chats/{slug}/messages/{message}', [ChatController::class, 'destroyMessage']);
    Route::post('/chats/{slug}/messages/{message}/react', [ChatController::class, 'react']);
    Route::post('/chats/{slug}/messages/{message}/pin', [ChatController::class, 'pin']);
    Route::get('/chats/{slug}/participants', [ChatController::class, 'participants']);
    // Кого можно упомянуть через «@» (все, у кого есть доступ к чату).
    Route::get('/chats/{slug}/members', [ChatController::class, 'members']);
    Route::get('/chats/{slug}/attachments/{kind}', [ChatController::class, 'attachments']);

    // --- Админка: только для админов (по Telegram ID) ---
    Route::middleware('admin')->prefix('admin')->group(function () {
        // Список админов: добавлять/удалять могут только админы, главного удалить нельзя.
        Route::get('/statuses', [CatalogController::class, 'statuses']);
        Route::get('/admins', [Admin\AdminController::class, 'index']);
        Route::post('/admins', [Admin\AdminController::class, 'store'])->middleware('panel.feature:'.PanelControls::ADMIN_ACCESS);
        Route::delete('/admins/{admin}', [Admin\AdminController::class, 'destroy'])->middleware('panel.feature:'.PanelControls::ADMIN_ACCESS);

        // Отчёты (multipart: обложка и html-файл, поэтому обновление — POST).
        Route::post('/reports', [Admin\ReportController::class, 'store']);
        Route::post('/reports/{report}', [Admin\ReportController::class, 'update']);
        Route::delete('/reports/{report}', [Admin\ReportController::class, 'destroy'])->middleware('panel.feature:'.PanelControls::CHAT_MODERATION);

        // Настройки чата: название и фото.
        Route::post('/chats/{slug}', [Admin\ChatController::class, 'update']);
    });
});
