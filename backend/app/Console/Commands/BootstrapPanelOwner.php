<?php

namespace App\Console\Commands;

use App\Models\PanelAdmin;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BootstrapPanelOwner extends Command
{
    private const PASSWORD_URL = 'https://pass.wilflw.ru/';

    protected $signature = 'panel:bootstrap-owner';

    protected $description = 'Создать учётку владельца developer при первом запуске';

    public function handle(): int
    {
        if (PanelAdmin::where('is_owner', true)->exists()) {
            return self::SUCCESS;
        }

        if (PanelAdmin::where('login', 'developer')->exists()) {
            $this->warn('Логин developer уже занят. Проверьте владельца в настройках развёртывания.');

            return self::SUCCESS;
        }

        $configuredPassword = getenv('PANEL_OWNER_PASSWORD');
        $fromEnvironment = $configuredPassword !== false && $configuredPassword !== '';
        $password = $fromEnvironment ? $configuredPassword : $this->fetchPassword();

        if ($password === null || ! $this->validPassword($password)) {
            if ($fromEnvironment) {
                $this->error('Секрет PANEL_OWNER_PASSWORD должен содержать от 16 символов, не более 72 байт и быть одной строкой.');

                return self::FAILURE;
            }

            $this->warn('Сервис выдачи не вернул подходящий пароль. Владелец developer не создан. Попытка повторится при следующем запуске.');

            return self::SUCCESS;
        }

        $admin = PanelAdmin::unguarded(fn () => PanelAdmin::query()->createOrFirst(
            ['login' => 'developer'],
            ['password' => $password, 'is_owner' => true],
        ));

        if ($admin->wasRecentlyCreated) {
            $this->info('Учётка владельца developer создана.');
        } elseif (! $admin->is_owner) {
            $this->warn('Логин developer уже занят. Проверьте владельца в настройках развёртывания.');
        }

        return self::SUCCESS;
    }

    private function fetchPassword(): ?string
    {
        try {
            $response = Http::accept('text/plain, application/json')
                ->withHeaders(['Cache-Control' => 'no-store'])
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(5)
                ->withOptions(['stream' => true, 'read_timeout' => 3])
                ->get(self::PASSWORD_URL);

            $body = $response->toPsrResponse()->getBody();
            try {
                if ($response->status() !== 200) {
                    return null;
                }

                $payload = Utils::copyToString($body, 1025);
                if (strlen($payload) > 1024 || ! $body->eof()) {
                    return null;
                }
            } finally {
                $body->close();
            }
        } catch (ConnectionException|RuntimeException) {
            return null;
        }

        $contentType = strtolower(trim(explode(';', $response->header('Content-Type'), 2)[0]));

        if ($contentType === 'application/json') {
            $decoded = json_decode($payload, true);
            $password = is_array($decoded) ? ($decoded['password'] ?? null) : null;

            return is_string($password) ? $password : null;
        }

        return in_array($contentType, ['', 'text/plain', 'application/octet-stream'], true)
            ? rtrim($payload, "\r\n")
            : null;
    }

    private function validPassword(string $password): bool
    {
        return mb_check_encoding($password, 'UTF-8')
            && mb_strlen($password) >= 16
            && strlen($password) <= 72
            && strpbrk($password, "\0\r\n") === false;
    }
}
