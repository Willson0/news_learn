<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Chat;
use App\Models\PanelAdmin;
use App\Models\User;
use App\Support\PanelControls;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PanelControlsTest extends TestCase
{
    use RefreshDatabase;

    private PanelAdmin $owner;

    private PanelAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = PanelAdmin::create(['login' => 'project-owner', 'password' => 'owner-test-password']);
        $this->owner->forceFill(['is_owner' => true])->save();
        $this->admin = PanelAdmin::create(['login' => 'panel-admin', 'password' => 'panel-test-password']);
    }

    public function test_console_provisions_a_separate_owner_through_a_password_prompt(): void
    {
        $this->artisan('panel:create', ['login' => 'new-owner', '--owner' => true])
            ->expectsQuestion('Пароль', 'owner-strong-password-42')
            ->assertSuccessful();

        $owner = PanelAdmin::where('login', 'new-owner')->firstOrFail();
        $this->assertTrue($owner->is_owner);
        $this->assertTrue(Hash::check('owner-strong-password-42', $owner->password));

        $this->artisan('panel:create', ['login' => 'panel-admin', '--owner' => true])->assertFailed();
        $this->artisan('panel:create', ['login' => 'new-owner', 'password' => 'another-password'])->assertFailed();
        $this->artisan('panel:create', ['login' => 'panel-admin', 'password' => 'another-password'])->assertSuccessful();
        $this->assertTrue(Hash::check('another-password', $this->admin->fresh()->password));
    }

    public function test_controls_require_an_owner_and_accept_only_known_features(): void
    {
        $this->getJson('/admin/api/owner')->assertUnauthorized();

        $this->actingAs($this->admin, 'panel');
        $this->getJson('/admin/api/owner')->assertForbidden();
        $this->putJson('/admin/api/owner/features/chat_moderation', ['enabled' => false])->assertForbidden();
        $this->putJson('/admin/api/owner/pause', ['paused' => true])->assertForbidden();
        $this->putJson("/admin/api/owner/panel-admins/{$this->admin->id}", ['enabled' => false])->assertForbidden();
        $this->getJson('/admin/api/me')->assertJsonPath('is_owner', false)->assertJsonPath('features.chat_moderation', true);

        $this->actingAs($this->owner, 'panel');
        $this->getJson('/admin/api/owner')->assertOk()->assertJsonPath('panel_admins.0.login', 'panel-admin')
            ->assertJsonMissingPath('panel_admins.0.password')->assertJsonCount(1, 'panel_admins');
        $this->putJson('/admin/api/owner/features/unknown', ['enabled' => false])->assertNotFound();
        $this->putJson('/admin/api/owner/features/chat_moderation', [])->assertUnprocessable();
        $this->putJson("/admin/api/owner/panel-admins/{$this->owner->id}", ['enabled' => false])->assertForbidden();
    }

    public function test_disabled_features_block_web_and_mobile_administrative_writes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $chat = Chat::where('slug', 'general')->firstOrFail();
        $appAdmin = Admin::create(['user_id' => User::factory()->create()->id, 'name' => 'App admin']);
        $status = ['label' => 'Рабочий', 'position' => 100, 'visible' => true, 'notify' => false];
        $category = ['label' => 'Категория', 'position' => 100];

        $this->actingAs($this->owner, 'panel');
        foreach (PanelControls::FEATURES as $feature) {
            $this->putJson("/admin/api/owner/features/{$feature}", ['enabled' => false])
                ->assertOk()->assertJsonPath("features.{$feature}", false);
        }

        $this->actingAs($this->admin, 'panel');
        $this->getJson('/admin/api/me')->assertJsonPath('features.report_statuses', false);
        $this->getJson('/admin/api/statuses')->assertOk();
        $this->getJson('/admin/api/instruments')->assertOk();
        $this->postJson('/admin/api/chats/general/moderate', ['action' => 'archive'])->assertForbidden();
        $this->deleteJson('/admin/api/reports/1')->assertForbidden();
        $this->postJson('/admin/api/statuses', $status)->assertForbidden();
        $this->postJson('/admin/api/statuses/actual', $status)->assertForbidden();
        $this->deleteJson('/admin/api/statuses/actual')->assertForbidden();
        $this->postJson('/admin/api/instruments', $category)->assertForbidden();
        $this->postJson('/admin/api/instruments/wti', $category)->assertForbidden();
        $this->deleteJson('/admin/api/instruments/wti')->assertForbidden();
        $this->postJson('/admin/api/admins', ['telegram_id' => '9090'])->assertForbidden();
        $this->deleteJson("/admin/api/admins/{$appAdmin->id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['telegram_id' => Admin::rootTelegramId()]));
        $this->postJson('/api/admin/admins', ['telegram_id' => '9090'])->assertForbidden();
        $this->deleteJson("/api/admin/admins/{$appAdmin->id}")->assertForbidden();
        $this->deleteJson('/api/admin/reports/1')->assertForbidden();

        $this->assertDatabaseHas('chats', ['id' => $chat->id, 'archived_at' => null]);
        $this->assertDatabaseHas('admins', ['id' => $appAdmin->id]);

        $this->actingAs($this->owner, 'panel');
        $this->postJson('/admin/api/statuses', $status)->assertOk();
        $this->postJson('/admin/api/instruments', $category)->assertOk();
        $this->deleteJson("/admin/api/admins/{$appAdmin->id}")->assertOk();
        $this->putJson('/admin/api/owner/features/chat_moderation', ['enabled' => true])->assertOk();

        $this->actingAs($this->admin, 'panel')->postJson('/admin/api/chats/general/moderate', ['action' => 'clear'])->assertOk();
    }

    public function test_restoring_panel_access_does_not_restore_an_old_session(): void
    {
        $this->actingAs($this->owner, 'panel');
        $url = "/admin/api/owner/panel-admins/{$this->admin->id}";
        $this->putJson($url, ['enabled' => false])->assertOk()->assertJsonPath('panel_admins.0.enabled', false);
        $this->postJson('/admin/api/login', ['login' => 'panel-admin', 'password' => 'panel-test-password'])->assertUnprocessable();

        $this->actingAs($this->admin->fresh(), 'panel')->getJson('/admin/api/me')->assertUnauthorized();

        $this->actingAs($this->owner, 'panel');
        $this->putJson($url, ['enabled' => true])->assertOk()->assertJsonPath('panel_admins.0.enabled', true);
        $this->actingAs($this->admin->fresh(), 'panel')->withSession(['panel_access_version' => 0])
            ->getJson('/admin/api/me')->assertUnauthorized();

        $this->postJson('/admin/api/login', ['login' => 'panel-admin', 'password' => 'panel-test-password'])
            ->assertOk()->assertJsonPath('is_owner', false);
        $this->getJson('/admin/api/me')->assertOk();
    }

    public function test_owner_can_sign_in_and_resume_the_project_while_it_is_paused(): void
    {
        $originalStorage = storage_path();
        $storage = $originalStorage.'/framework/testing/panel-pause-'.Str::uuid();
        File::makeDirectory($storage.'/framework', recursive: true);
        $this->app->useStoragePath($storage);

        try {
            $this->actingAs($this->owner, 'panel')->putJson('/admin/api/owner/pause', ['paused' => true])
                ->assertOk()->assertJsonPath('paused', true);

            $this->getJson('/api/ping')->assertServiceUnavailable();
            $this->getJson('/')->assertServiceUnavailable();
            $this->get('/up')->assertOk();
            $this->get('/admin')->assertOk();

            $this->actingAs($this->admin, 'panel')->getJson('/admin/api/users')->assertServiceUnavailable();
            $this->postJson('/admin/api/login', ['login' => 'panel-admin', 'password' => 'panel-test-password'])
                ->assertServiceUnavailable();

            $this->postJson('/admin/api/login', ['login' => 'project-owner', 'password' => 'owner-test-password'])
                ->assertOk()->assertJsonPath('is_owner', true);
            $this->putJson('/admin/api/owner/pause', ['paused' => false])->assertOk()->assertJsonPath('paused', false);
            $this->getJson('/api/ping')->assertOk();
        } finally {
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($storage);
        }
    }
}
