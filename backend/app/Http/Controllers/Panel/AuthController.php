<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\PanelAdmin;
use App\Support\PanelControls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Вход в веб-админку логином и паролем (сессия) и смена этих данных.
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('panel');
        if (! $guard->attempt(['login' => $data['login'], 'password' => $data['password'], 'enabled' => true])) {
            throw ValidationException::withMessages(['login' => 'Неверный логин или пароль.']);
        }

        /** @var PanelAdmin $admin */
        $admin = $guard->user();
        if (! $admin->is_owner && PanelControls::paused()) {
            $this->logout($request);
            PanelControls::abortForPause();
        }

        $request->session()->regenerate();
        $request->session()->put('panel_access_version', $admin->access_version);

        return $this->me($request);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('panel')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['status' => 'ok']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var PanelAdmin $admin */
        $admin = $request->user('panel');

        return response()->json([
            'login' => $admin->login,
            'is_owner' => $admin->is_owner,
            'features' => PanelControls::features($admin),
        ]);
    }

    /**
     * Смена логина и/или пароля админки. Текущий пароль обязателен.
     */
    public function update(Request $request): JsonResponse
    {
        /** @var PanelAdmin $admin */
        $admin = $request->user('panel');

        $minimumLength = $admin->is_owner ? 16 : 10;
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'login' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('panel_admins', 'login')->ignore($admin->id)],
            'password' => ['sometimes', 'nullable', 'string', "min:{$minimumLength}", 'confirmed', 'regex:/[A-Za-zА-Яа-я]/u', 'regex:/\d/'],
        ], [
            'current_password.required' => 'Введите текущий пароль',
            'login.unique' => 'Такой логин уже занят',
            'password.min' => "Пароль должен быть не короче {$minimumLength} символов",
            'password.regex' => 'В пароле должны быть буквы и цифры',
            'password.confirmed' => 'Пароли не совпадают',
        ]);

        if (! Hash::check($data['current_password'], $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'Неверный текущий пароль']);
        }

        if (strlen($data['password'] ?? '') > 72) {
            throw ValidationException::withMessages(['password' => 'Пароль должен занимать не более 72 байт.']);
        }

        if (isset($data['login'])) {
            $admin->login = $data['login'];
        }
        if (! empty($data['password'])) {
            $admin->password = $data['password'];
            $admin->increment('access_version', extra: [
                'login' => $admin->login,
                'password' => $admin->password,
            ]);
            $request->session()->regenerate();
            $request->session()->put('panel_access_version', $admin->access_version);
        } else {
            $admin->save();
        }

        return $this->me($request);
    }
}
