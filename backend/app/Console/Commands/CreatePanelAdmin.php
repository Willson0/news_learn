<?php

namespace App\Console\Commands;

use App\Models\PanelAdmin;
use Illuminate\Console\Command;

class CreatePanelAdmin extends Command
{
    protected $signature = 'panel:create {login} {password?} {--owner : Создать отдельную учётку владельца}';

    protected $description = 'Создать учётку веб-админки';

    public function handle(): int
    {
        $login = trim((string) $this->argument('login'));
        if ($login === '' || mb_strlen($login) > 255) {
            $this->error('Укажите логин длиной от 1 до 255 символов.');

            return self::FAILURE;
        }

        $owner = (bool) $this->option('owner');
        $admin = PanelAdmin::firstOrNew(['login' => $login]);
        if ($admin->is_owner || ($owner && $admin->exists)) {
            $this->error('Для учётки владельца выберите новый логин.');

            return self::FAILURE;
        }

        $password = $this->argument('password');
        if ($owner && ($password !== null || ! $this->input->isInteractive())) {
            $this->error('Запустите команду владельца в интерактивном терминале и введите пароль в скрытом приглашении.');

            return self::FAILURE;
        }

        $password ??= $this->secret('Пароль', fallback: ! $owner);
        $minimumLength = $owner ? 16 : 10;
        if (! is_string($password) || mb_strlen($password) < $minimumLength || strlen($password) > 72) {
            $this->error("Пароль должен содержать не менее {$minimumLength} символов и не более 72 байт.");

            return self::FAILURE;
        }

        $admin->password = $password;
        $admin->is_owner = $owner;
        if ($admin->exists) {
            $admin->increment('access_version', extra: ['password' => $admin->password]);
        } else {
            $admin->save();
        }

        $this->info($owner ? 'Учётка владельца создана.' : 'Учётка веб-админки сохранена.');

        return self::SUCCESS;
    }
}
