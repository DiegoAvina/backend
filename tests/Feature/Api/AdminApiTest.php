<?php

use App\Enums\RequestStatus;
use App\Enums\SiteMode;
use App\Enums\UserRole;
use App\Jobs\RevalidateFrontendContent;
use App\Models\Lead;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Services\Settings\SiteSettings;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/**
 * Crea un usuario con rol y lo autentica con un token Sanctum.
 */
function actingAsApiRole(UserRole $role, array $attributes = []): User
{
    $user = actingAsRole($role, $attributes);
    Sanctum::actingAs($user);

    return $user;
}

describe('authentication', function () {
    it('issues a token to an active panel user', function () {
        $user = actingAsRole(UserRole::Sales, ['email' => 'ventas@example.com']);
        auth()->logout();

        $response = $this->postJson('/api/v1/admin/auth/token', [
            'email' => 'ventas@example.com',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'ventas@example.com')
            ->assertJsonPath('data.user.role.value', 'sales');

        expect($response->json('data.token'))->toBeString()
            ->and($user->tokens()->sole()->name)->toBe('Pixel 8')
            ->and($user->tokens()->sole()->expires_at)->not->toBeNull();

        $this->withToken($response->json('data.token'))->getJson('/api/v1/admin/me')->assertOk();
    });

    it('rejects wrong passwords, inactive users and users without a role with the same message', function (Closure $makeUser) {
        $makeUser();

        $this->postJson('/api/v1/admin/auth/token', [
            'email' => 'cuenta@example.com',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Las credenciales no son válidas.');
    })->with([
        'wrong password' => fn () => fn () => actingAsRole(UserRole::Admin, ['email' => 'cuenta@example.com', 'password' => 'otra-clave']),
        'inactive' => fn () => fn () => actingAsRole(UserRole::Admin, ['email' => 'cuenta@example.com', 'is_active' => false]),
        'no role' => fn () => fn () => User::factory()->create(['email' => 'cuenta@example.com']),
    ]);

    it('requires a token', function () {
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized()->assertJsonPath('success', false);
    });

    it('blocks a token whose user was deactivated', function () {
        $user = actingAsApiRole(UserRole::Admin);
        $user->forceFill(['is_active' => false])->save();

        $this->getJson('/api/v1/admin/me')->assertForbidden();
    });

    it('revokes the current token on logout', function () {
        $user = actingAsRole(UserRole::Admin);
        $token = $user->createToken('Pixel 8')->plainTextToken;
        auth()->logout();

        $this->withToken($token)->deleteJson('/api/v1/admin/auth/token')->assertOk();

        expect($user->tokens()->count())->toBe(0);
    });

    it('describes the user and the permissions the app needs', function () {
        actingAsApiRole(UserRole::Editor);

        $this->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('data.role.label', 'Editor')
            ->assertJsonPath('data.permissions', [
                'dashboard.content', 'products.view', 'services.view', 'solutions.view',
                'industries.view', 'categories.view', 'articles.view',
            ]);
    });
});

describe('dashboard', function () {
    it('shows commercial figures only to roles with the commercial dashboard', function (UserRole $role, bool $commercial, bool $content) {
        (new SettingsSeeder)->run();
        actingAsApiRole($role, ['name' => 'Ana López']);
        Lead::factory()->count(2)->create();

        $response = $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Ana')
            ->assertJsonPath('data.site_mode.value', 'live');

        expect($response->json('data.commercial') !== null)->toBe($commercial)
            ->and($response->json('data.content') !== null)->toBe($content);

        if ($commercial) {
            expect($response->json('data.commercial.kpis.new_leads'))->toBe(2)
                ->and($response->json('data.commercial.trends.leads'))->toHaveCount(6)
                ->and($response->json('data.commercial.leads_per_month'))->toHaveCount(12);
        }
    })->with([
        'sales' => [UserRole::Sales, true, false],
        'editor' => [UserRole::Editor, false, true],
        'admin' => [UserRole::Admin, true, true],
    ]);
});

describe('leads', function () {
    it('lists leads with search, status filter and request counts', function () {
        actingAsApiRole(UserRole::Sales);
        $match = Lead::factory()->create(['name' => 'Laura Méndez', 'company' => 'Aceros del Norte']);
        QuoteRequest::factory()->for($match)->create();
        Lead::factory()->create(['name' => 'Otro Prospecto']);

        $this->getJson('/api/v1/admin/leads?search=Aceros')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Laura Méndez')
            ->assertJsonPath('data.0.status.label', 'Nuevo')
            ->assertJsonPath('data.0.requests_count', 1);

        $this->getJson('/api/v1/admin/leads?status=converted')->assertOk()->assertJsonPath('meta.total', 0);
    });

    it('rejects unknown filters', function () {
        actingAsApiRole(UserRole::Sales);

        $this->getJson('/api/v1/admin/leads?orden=nombre')->assertUnprocessable();
    });

    it('denies leads to roles without commercial access', function () {
        actingAsApiRole(UserRole::Editor);
        $lead = Lead::factory()->create();

        $this->getJson('/api/v1/admin/leads')->assertForbidden();
        $this->getJson("/api/v1/admin/leads/{$lead->id}")->assertForbidden();
    });

    it('shows a lead with its requests and what the user can do', function () {
        actingAsApiRole(UserRole::Viewer);
        $lead = Lead::factory()->create();
        QuoteRequest::factory()->for($lead)->create();

        $this->getJson("/api/v1/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.requests.0.type', 'Cotización')
            ->assertJsonPath('data.requests.0.type_key', 'quotes')
            ->assertJsonPath('data.abilities', ['change_status' => false, 'add_note' => false, 'assign' => false]);
    });

    it('changes the status and records it in the history', function () {
        $user = actingAsApiRole(UserRole::Sales, ['name' => 'Ana López']);
        $lead = Lead::factory()->create();

        $this->patchJson("/api/v1/admin/leads/{$lead->id}/status", ['status' => 'contacted'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'contacted')
            ->assertJsonPath('data.history.0.to.value', 'contacted')
            ->assertJsonPath('data.history.0.user', $user->name);

        expect($lead->refresh()->status)->toBe(RequestStatus::Contacted);
    });

    it('adds an internal note', function () {
        actingAsApiRole(UserRole::Sales, ['name' => 'Ana López']);
        $lead = Lead::factory()->create();

        $this->postJson("/api/v1/admin/leads/{$lead->id}/notes", ['body' => 'Llamar el lunes.'])
            ->assertCreated()
            ->assertJsonPath('data.notes.0.body', 'Llamar el lunes.')
            ->assertJsonPath('data.notes.0.author', 'Ana López');
    });

    it('forbids changes to read-only roles', function () {
        actingAsApiRole(UserRole::Viewer);
        $lead = Lead::factory()->create();

        $this->patchJson("/api/v1/admin/leads/{$lead->id}/status", ['status' => 'contacted'])->assertForbidden();
        $this->postJson("/api/v1/admin/leads/{$lead->id}/notes", ['body' => 'Hola'])->assertForbidden();

        expect($lead->refresh()->status)->toBe(RequestStatus::New);
    });
});

describe('site mode', function () {
    beforeEach(fn () => (new SettingsSeeder)->run());

    it('lets admins switch the public site mode', function () {
        actingAsApiRole(UserRole::Admin);
        Queue::fake();

        $this->patchJson('/api/v1/admin/site-mode', ['site_mode' => 'maintenance'])
            ->assertOk()
            ->assertJsonPath('data.label', 'En mantenimiento');

        expect(app(SiteSettings::class)->siteMode())->toBe(SiteMode::Maintenance);
        Queue::assertPushed(RevalidateFrontendContent::class);
    });

    it('forbids it to roles without settings permission', function () {
        actingAsApiRole(UserRole::Sales);

        $this->patchJson('/api/v1/admin/site-mode', ['site_mode' => 'maintenance'])->assertForbidden();

        expect(app(SiteSettings::class)->siteMode())->toBe(SiteMode::Live);
    });
});
