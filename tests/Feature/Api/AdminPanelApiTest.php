<?php

use App\Enums\ArticleStatus;
use App\Enums\RequestStatus;
use App\Enums\SettingKey;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Lead;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Solution;
use App\Models\User;
use App\Services\Settings\SiteSettings;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * Crea un usuario con rol y lo autentica con un token Sanctum.
 */
function asApiRole(UserRole $role, array $attributes = []): User
{
    $user = actingAsRole($role, $attributes);
    Sanctum::actingAs($user);

    return $user;
}

beforeEach(fn () => Queue::fake());

describe('content', function () {
    it('lists the content types the user can see', function () {
        asApiRole(UserRole::Editor);
        Product::factory()->count(2)->create();
        Product::factory()->unpublished()->create();

        $types = collect($this->getJson('/api/v1/admin/content')->assertOk()->json('data'))->keyBy('type');

        expect($types->keys()->all())->toBe(['products', 'services', 'solutions', 'industries', 'categories', 'articles'])
            ->and($types['products']['total'])->toBe(3)
            ->and($types['products']['published'])->toBe(2)
            ->and($types['categories']['published'])->toBeNull();
    });

    it('creates content hidden, with lists, highlights and SEO', function () {
        asApiRole(UserRole::Editor);
        $category = Category::factory()->create();

        $response = $this->postJson('/api/v1/admin/content/products', [
            'name' => 'Inventarios',
            'slug' => 'inventarios',
            'tagline' => 'Controla tu almacén',
            'description' => 'Inventario en tiempo real.',
            'status' => 'beta',
            'category_id' => $category->id,
            'features' => ['Alertas', '  ', 'Reportes'],
            'modules' => [['title' => 'Compras', 'description' => 'Órdenes de compra']],
            'seo' => ['title' => 'Inventarios en la nube'],
        ])->assertCreated()
            ->assertJsonPath('data.published', false)
            ->assertJsonPath('data.values.features', ['Alertas', 'Reportes'])
            ->assertJsonPath('data.abilities.publish', true);

        $product = Product::query()->findOrFail($response->json('data.id'));
        expect($response->json('data.values')['seo.title'])->toBe('Inventarios en la nube')
            ->and($product->seo['title'])->toBe('Inventarios en la nube')
            ->and($product->is_published)->toBeFalse()
            ->and($product->modules)->toBe([['title' => 'Compras', 'description' => 'Órdenes de compra']]);
    });

    it('validates slugs and required fields', function () {
        asApiRole(UserRole::Editor);
        Product::factory()->create(['slug' => 'ocupado']);

        $this->postJson('/api/v1/admin/content/products', ['name' => 'X', 'slug' => 'ocupado'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug', 'status']);

        $this->postJson('/api/v1/admin/content/products', ['name' => 'X', 'slug' => 'Con Espacios', 'status' => 'beta', 'tagline' => 'T', 'description' => 'D'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    });

    it('updates fields and related records', function () {
        asApiRole(UserRole::Editor);
        $solution = Solution::factory()->create();
        $service = Service::factory()->create();

        $this->patchJson("/api/v1/admin/content/solutions/{$solution->id}", [
            'headline' => 'Nuevo titular',
            'services' => [$service->id],
        ])->assertOk()
            ->assertJsonPath('data.values.headline', 'Nuevo titular')
            ->assertJsonPath('data.values.services', [$service->id]);

        expect($solution->services()->pluck('services.id')->all())->toBe([$service->id]);
    });

    it('publishes and unpublishes, and only deletes what is hidden', function () {
        asApiRole(UserRole::Editor);
        $product = Product::factory()->unpublished()->create();

        $this->postJson("/api/v1/admin/content/products/{$product->id}/publish")->assertOk()->assertJsonPath('data.published', true);
        $this->deleteJson("/api/v1/admin/content/products/{$product->id}")->assertForbidden();

        $this->postJson("/api/v1/admin/content/products/{$product->id}/unpublish")->assertOk()->assertJsonPath('data.published', false);
        $this->deleteJson("/api/v1/admin/content/products/{$product->id}")->assertOk();

        expect(Product::query()->find($product->id))->toBeNull();
    });

    it('creates articles as drafts by the current author and publishes them with a date', function () {
        $user = asApiRole(UserRole::Editor);

        $id = $this->postJson('/api/v1/admin/content/articles', ['title' => 'Guía', 'slug' => 'guia', 'excerpt' => 'Resumen', 'body' => 'Texto'])
            ->assertCreated()
            ->assertJsonPath('data.status_label', 'Borrador')
            ->json('data.id');

        $this->postJson("/api/v1/admin/content/articles/{$id}/publish")->assertOk();

        $article = Article::query()->findOrFail($id);
        expect($article->author_id)->toBe($user->id)
            ->and($article->status)->toBe(ArticleStatus::Published)
            ->and($article->published_at)->not->toBeNull();
    });

    it('uploads an image and removes the previous one', function () {
        Storage::fake('public');
        asApiRole(UserRole::Editor);
        Storage::disk('public')->put('products/anterior.png', 'x');
        $product = Product::factory()->create(['image' => 'products/anterior.png']);

        $url = $this->post("/api/v1/admin/content/products/{$product->id}/image", [
            'image' => UploadedFile::fake()->image('foto.png', 600, 400),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.image_url');

        expect($url)->toContain('/products/')
            ->and($product->refresh()->image)->not->toBe('products/anterior.png');
        Storage::disk('public')->assertMissing('products/anterior.png');
        Storage::disk('public')->assertExists($product->image);
    });

    it('denies content changes to read-only roles', function () {
        asApiRole(UserRole::Sales);
        $product = Product::factory()->create();

        $this->getJson("/api/v1/admin/content/products/{$product->id}")->assertOk()->assertJsonPath('data.abilities.update', false);
        $this->patchJson("/api/v1/admin/content/products/{$product->id}", ['name' => 'Otro'])->assertForbidden();
        $this->postJson('/api/v1/admin/content/products', ['name' => 'X', 'slug' => 'x', 'status' => 'beta'])->assertForbidden();
    });
});

describe('commercial', function () {
    it('summarizes each request type with its new records', function () {
        asApiRole(UserRole::Sales);
        QuoteRequest::factory()->count(2)->create();

        $types = collect($this->getJson('/api/v1/admin/commercial')->assertOk()->json('data'))->keyBy('type');

        expect($types['quotes']['total'])->toBe(2)
            ->and($types['quotes']['new'])->toBe(2)
            ->and($types->keys()->all())->toBe(['leads', 'quotes', 'demos', 'diagnostics', 'contacts']);
    });

    it('lists and shows a request with its details', function () {
        asApiRole(UserRole::Sales);
        $quote = QuoteRequest::factory()->for(Lead::factory()->state(['name' => 'Laura Méndez']))->create();

        $this->getJson('/api/v1/admin/commercial/quotes?search=Laura')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Laura Méndez');

        $this->getJson("/api/v1/admin/commercial/quotes/{$quote->id}")
            ->assertOk()
            ->assertJsonPath('data.lead.name', 'Laura Méndez')
            ->assertJsonPath('data.details.0.label', 'Servicio')
            ->assertJsonPath('data.abilities', ['change_status' => true, 'add_note' => true, 'assign' => true]);
    });

    it('changes status, adds notes and assigns a responsible person', function () {
        $user = asApiRole(UserRole::Sales);
        $quote = QuoteRequest::factory()->create();

        $this->patchJson("/api/v1/admin/commercial/quotes/{$quote->id}/status", ['status' => 'negotiating'])
            ->assertOk()
            ->assertJsonPath('data.history.0.to.value', 'negotiating');

        $this->postJson("/api/v1/admin/commercial/quotes/{$quote->id}/notes", ['body' => 'Enviar propuesta'])
            ->assertCreated()
            ->assertJsonPath('data.notes.0.body', 'Enviar propuesta');

        $this->patchJson("/api/v1/admin/commercial/quotes/{$quote->id}/assignee", ['assigned_to' => $user->id])
            ->assertOk()
            ->assertJsonPath('data.assignee', $user->name);

        expect($quote->refresh()->status)->toBe(RequestStatus::Negotiating)
            ->and($quote->assigned_to)->toBe($user->id);
    });

    it('assigns leads and rejects people who cannot be responsible', function () {
        $user = asApiRole(UserRole::Sales);
        $lead = Lead::factory()->create();
        $editor = User::factory()->create();
        $editor->assignRole(UserRole::Editor->value);

        $this->patchJson("/api/v1/admin/commercial/leads/{$lead->id}/assignee", ['assigned_to' => $editor->id])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/commercial/leads/{$lead->id}/assignee", ['assigned_to' => $user->id])->assertOk();

        expect($lead->refresh()->assigned_to)->toBe($user->id);
    });

    it('lets read-only roles view but not change requests', function () {
        asApiRole(UserRole::Viewer);
        $quote = QuoteRequest::factory()->create();

        $this->getJson("/api/v1/admin/commercial/quotes/{$quote->id}")->assertOk();
        $this->patchJson("/api/v1/admin/commercial/quotes/{$quote->id}/status", ['status' => 'contacted'])->assertForbidden();
        $this->patchJson("/api/v1/admin/commercial/quotes/{$quote->id}/assignee", ['assigned_to' => null])->assertForbidden();
    });
});

describe('administration', function () {
    it('reads and saves the site settings', function () {
        (new SettingsSeeder)->run();
        asApiRole(UserRole::Admin);

        $sections = collect($this->getJson('/api/v1/admin/settings')->assertOk()->json('data'))->keyBy('group');
        expect($sections->keys())->toContain('brand', 'notifications');

        $this->patchJson('/api/v1/admin/settings', ['values' => ['brand_name' => 'Mi Empresa', 'contact_email' => 'no-es-correo']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_email']);

        $this->patchJson('/api/v1/admin/settings', ['values' => ['brand_name' => 'Mi Empresa']])->assertOk();

        expect(app(SiteSettings::class)->get(SettingKey::BrandName))->toBe('Mi Empresa');
    });

    it('denies settings, users, roles and audit to roles without permission', function () {
        asApiRole(UserRole::Sales);

        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
    });

    it('creates users with an assignable role only', function () {
        asApiRole(UserRole::Admin);

        $this->postJson('/api/v1/admin/users', [
            'name' => 'Nueva Persona', 'email' => 'Nueva@Example.com', 'password' => 'ClaveSegura123', 'role' => 'sales',
        ])->assertCreated()->assertJsonPath('data.role.value', 'sales');

        expect(User::query()->where('email', 'nueva@example.com')->sole()->hasRole('sales'))->toBeTrue();

        $this->postJson('/api/v1/admin/users', [
            'name' => 'Intento', 'email' => 'intento@example.com', 'password' => 'ClaveSegura123', 'role' => 'super_admin',
        ])->assertForbidden();

        expect(User::query()->where('email', 'intento@example.com')->exists())->toBeFalse();
    });

    it('never lets users deactivate themselves', function () {
        $admin = asApiRole(UserRole::Admin);

        $this->patchJson("/api/v1/admin/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'is_active' => false,
        ])->assertOk();

        expect($admin->refresh()->is_active)->toBeTrue();
    });

    it('lists roles with their permission and user counts', function () {
        asApiRole(UserRole::SuperAdmin);

        $roles = collect($this->getJson('/api/v1/admin/roles')->assertOk()->json('data'))->keyBy('name');

        expect($roles['super_admin']['users_count'])->toBe(1)
            ->and($roles['super_admin']['can_update'])->toBeFalse()
            ->and($roles['viewer']['can_update'])->toBeTrue();
    });

    it('edits role permissions and audits the change', function () {
        asApiRole(UserRole::SuperAdmin);
        $role = Role::findByName(UserRole::Viewer->value, 'web');

        $detail = $this->getJson("/api/v1/admin/roles/{$role->id}")->assertOk()->json('data');
        expect(collect($detail['groups'])->pluck('module'))->toContain('products', 'leads');

        $this->patchJson("/api/v1/admin/roles/{$role->id}", ['permissions' => ['products.view']])->assertOk();

        expect($role->refresh()->permissions->pluck('name')->all())->toBe(['products.view'])
            ->and(AuditLog::query()->where('event', 'permissions_updated')->exists())->toBeTrue();
    });

    it('never edits the super administrator role', function () {
        asApiRole(UserRole::SuperAdmin);
        $role = Role::findByName(UserRole::SuperAdmin->value, 'web');

        $this->patchJson("/api/v1/admin/roles/{$role->id}", ['permissions' => []])->assertForbidden();
    });

    it('lists the audit log with readable events', function () {
        asApiRole(UserRole::Admin);
        app(SiteSettings::class)->update(['brand_name' => 'Auditada']);

        $this->getJson('/api/v1/admin/audit-logs?event=settings_updated')
            ->assertOk()
            ->assertJsonPath('data.0.event_label', 'Configuración');
    });
});
