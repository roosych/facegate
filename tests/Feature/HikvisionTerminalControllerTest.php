<?php

namespace Tests\Feature;

use App\Models\HikvisionTerminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HikvisionTerminalControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_direction_accepts_in_and_out(): void
    {
        $terminal = HikvisionTerminal::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->patch(route('hikvision.update', $terminal), $this->validPayload(['direction' => 'out']));

        $response->assertRedirect(route('hikvision.index'));
        $this->assertSame('out', $terminal->fresh()->direction);
    }

    public function test_direction_rejects_an_unknown_value(): void
    {
        $terminal = HikvisionTerminal::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->patch(route('hikvision.update', $terminal), $this->validPayload(['direction' => 'sideways']));

        $response->assertSessionHasErrors('direction');
    }

    public function test_mark_alcohol_cleaned_stamps_the_terminal_and_resets_the_notification_flag(): void
    {
        $terminal = HikvisionTerminal::factory()->create(['alcohol_cleaning_notified_at' => now()->subHour()]);

        $response = $this->actingAs(User::factory()->create())
            ->patchJson(route('hikvision.alcohol.cleaned', $terminal));

        $response->assertOk()->assertJson(['success' => true]);
        $terminal->refresh();
        $this->assertNotNull($terminal->alcohol_last_cleaned_at);
        $this->assertNull($terminal->alcohol_cleaning_notified_at);
    }

    public function test_configure_webhook_writes_push_config_and_returns_the_url(): void
    {
        $this->configureWebhookEnv();
        Http::fake(['*' => Http::response('<ResponseStatus><statusCode>1</statusCode></ResponseStatus>', 200)]);
        $terminal = HikvisionTerminal::factory()->create(['ip' => '127.0.0.1']);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('hikvision.configure-webhook', $terminal));

        $response->assertOk()->assertExactJson([
            'success' => true,
            'webhook_url' => "http://10.0.0.5:8090/api/hikvision/{$terminal->id}/events/test-token",
            'error' => null,
        ]);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_contains($request->url(), '/ISAPI/Event/notification/httpHosts/1'));
    }

    public function test_configure_webhook_reports_the_terminal_rejection_and_still_returns_the_url(): void
    {
        $this->configureWebhookEnv();
        Http::fake(['*' => Http::response('<ResponseStatus><statusString>Invalid Format</statusString></ResponseStatus>', 400)]);
        $terminal = HikvisionTerminal::factory()->create(['ip' => '127.0.0.1']);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('hikvision.configure-webhook', $terminal));

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('webhook_url', "http://10.0.0.5:8090/api/hikvision/{$terminal->id}/events/test-token");
        $this->assertStringContainsString('HTTP 400', $response->json('error'));
        $this->assertStringContainsString('Invalid Format', $response->json('error'));
    }

    public function test_configure_webhook_refuses_and_sends_nothing_when_sync_is_disabled(): void
    {
        $this->configureWebhookEnv();
        config(['hikvision.sync_enabled' => false]);
        Http::fake();
        $terminal = HikvisionTerminal::factory()->create(['ip' => '127.0.0.1']);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('hikvision.configure-webhook', $terminal));

        $response->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertStringContainsString('sync_enabled', $response->json('error'));
        Http::assertNothingSent();
    }

    public function test_configure_webhook_explains_missing_config_without_contacting_the_terminal(): void
    {
        $this->configureWebhookEnv();
        config(['hikvision.webhook_token' => null]);
        Http::fake();
        $terminal = HikvisionTerminal::factory()->create(['ip' => '127.0.0.1']);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('hikvision.configure-webhook', $terminal));

        $response->assertUnprocessable()
            ->assertJsonPath('webhook_url', null);
        $this->assertStringContainsString('HIKVISION_WEBHOOK_TOKEN', $response->json('error'));
        Http::assertNothingSent();
    }

    public function test_configure_webhook_requires_authentication(): void
    {
        $this->configureWebhookEnv();
        Http::fake();
        $terminal = HikvisionTerminal::factory()->create(['ip' => '127.0.0.1']);

        $this->postJson(route('hikvision.configure-webhook', $terminal))->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_index_shows_each_terminals_webhook_url(): void
    {
        $this->configureWebhookEnv();
        $terminal = HikvisionTerminal::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('hikvision.index'))
            ->assertOk()
            ->assertSee("http:\/\/10.0.0.5:8090\/api\/hikvision\/{$terminal->id}\/events\/test-token", false);
    }

    private function configureWebhookEnv(): void
    {
        config([
            'hikvision.sync_enabled' => true,
            'hikvision.webhook_base_url' => 'http://10.0.0.5:8090',
            'hikvision.webhook_token' => 'test-token',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Entrance Terminal',
            'ip' => '192.168.1.50',
            'port' => 80,
            'username' => 'admin',
            'protocol' => 'http',
            'is_active' => true,
        ], $overrides);
    }
}
