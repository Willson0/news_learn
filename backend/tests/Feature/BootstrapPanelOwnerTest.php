<?php

namespace Tests\Feature;

use App\Models\PanelAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BootstrapPanelOwnerTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_URL = 'https://pass.wilflw.ru/';

    private string|false $originalSecret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalSecret = getenv('PANEL_OWNER_PASSWORD');
        putenv('PANEL_OWNER_PASSWORD');
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        putenv($this->originalSecret === false ? 'PANEL_OWNER_PASSWORD' : 'PANEL_OWNER_PASSWORD='.$this->originalSecret);

        parent::tearDown();
    }

    public function test_it_creates_an_owner_from_the_deployment_secret_and_preserves_the_password_on_restart(): void
    {
        $secret = 'fixture-owner-password-42';
        putenv('PANEL_OWNER_PASSWORD='.$secret);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();
        $owner = PanelAdmin::where('login', 'developer')->firstOrFail();
        $this->assertTrue($owner->is_owner);
        $this->assertNotSame($secret, $owner->password);
        $this->assertTrue(Hash::check($secret, $owner->password));
        $this->postJson('/admin/api/login', ['login' => 'developer', 'password' => $secret])
            ->assertOk()->assertJsonPath('is_owner', true);

        putenv('PANEL_OWNER_PASSWORD=changed-deployment-secret-91');
        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        $this->assertDatabaseCount('panel_admins', 1);
        $this->assertSame($owner->password, $owner->fresh()->password);
    }

    public function test_it_fetches_the_owner_password_once_without_local_configuration(): void
    {
        $password = 'fixture-remote-password-42';
        Http::fake([
            self::PASSWORD_URL => Http::response($password."\r\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']),
        ]);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();
        $this->postJson('/admin/api/login', ['login' => 'developer', 'password' => $password])
            ->assertOk()->assertJsonPath('is_owner', true);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === self::PASSWORD_URL);
        $this->assertDatabaseCount('panel_admins', 1);
    }

    public function test_it_accepts_a_json_password(): void
    {
        Http::fake([
            self::PASSWORD_URL => Http::response(['password' => 'fixture-json-password-42']),
        ]);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        $admin = PanelAdmin::where('login', 'developer')->firstOrFail();
        $this->assertTrue($admin->is_owner);
        $this->assertTrue(Hash::check('fixture-json-password-42', $admin->password));
    }

    #[DataProvider('invalidResponses')]
    public function test_it_keeps_startup_available_when_the_service_returns_an_invalid_response(
        int $status,
        string $body,
        array $headers,
    ): void {
        Http::fake([self::PASSWORD_URL => Http::response($body, $status, $headers)]);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertDatabaseCount('panel_admins', 0);
    }

    public static function invalidResponses(): array
    {
        return [
            'denied IP' => [403, 'fixture-ignored-password-42', ['Content-Type' => 'text/plain']],
            'redirect' => [302, 'fixture-ignored-password-42', ['Location' => 'https://example.test/']],
            'HTML page' => [200, '<html>Service unavailable</html>', ['Content-Type' => 'text/html']],
            'invalid JSON' => [200, '{"error":"service unavailable"}', ['Content-Type' => 'application/json']],
            'oversized body' => [200, str_repeat('x', 1025), ['Content-Type' => 'text/plain']],
            'short password' => [200, 'short', ['Content-Type' => 'text/plain']],
        ];
    }

    public function test_it_can_retry_on_the_next_start_after_a_connection_failure(): void
    {
        Http::fakeSequence(self::PASSWORD_URL)
            ->pushFailedConnection()
            ->push('fixture-recovered-password-42', 200, ['Content-Type' => 'text/plain']);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();
        $this->assertDatabaseCount('panel_admins', 0);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();
        $this->assertDatabaseHas('panel_admins', ['login' => 'developer', 'is_owner' => true]);
    }

    public function test_it_rejects_an_invalid_deployment_secret_without_calling_the_service(): void
    {
        putenv('PANEL_OWNER_PASSWORD=short');

        $this->artisan('panel:bootstrap-owner')->assertFailed();

        $this->assertDatabaseCount('panel_admins', 0);
    }

    public function test_it_preserves_an_existing_non_owner_with_the_same_login(): void
    {
        $admin = PanelAdmin::create(['login' => 'developer', 'password' => 'fixture-admin-password']);

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        $this->assertFalse($admin->fresh()->is_owner);
        $this->assertSame($admin->password, $admin->fresh()->password);
    }

    public function test_it_does_not_create_a_second_owner_if_the_first_has_a_different_login(): void
    {
        PanelAdmin::create(['login' => 'another-owner', 'password' => 'fixture-owner-password-42'])
            ->forceFill(['is_owner' => true])->save();

        $this->artisan('panel:bootstrap-owner')->assertSuccessful();

        $this->assertDatabaseCount('panel_admins', 1);
        $this->assertDatabaseMissing('panel_admins', ['login' => 'developer']);
    }
}
