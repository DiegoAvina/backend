<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ArticleStatus;
use App\Filament\Support\ContentFields;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Article;
use App\Services\Admin\ContentRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Contenido público desde la app móvil. Mismas policies, observers (auditoría,
 * revalidación del sitio, limpieza de imágenes) y reglas que el panel web.
 */
class ContentController extends Controller
{
    /**
     * Tipos de contenido que el usuario puede ver, con su total.
     */
    public function types(Request $request): JsonResponse
    {
        $types = [];

        foreach (ContentRegistry::TYPES as $type) {
            $meta = ContentRegistry::meta($type);

            if (! $request->user()->can('viewAny', $meta['model'])) {
                continue;
            }

            $query = $meta['model']::query();
            $types[] = [
                'type' => $type,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'total' => (clone $query)->count(),
                'published' => match ($meta['publish']) {
                    'flag' => (clone $query)->where('is_published', true)->count(),
                    'status' => (clone $query)->where('status', ArticleStatus::Published)->count(),
                    default => null,
                },
                'can_create' => $request->user()->can('create', $meta['model']),
            ];
        }

        return ApiResponse::success($types);
    }

    public function index(Request $request, string $type): JsonResponse
    {
        $meta = ContentRegistry::meta($type);
        Gate::authorize('viewAny', $meta['model']);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'published' => ['sometimes', 'nullable', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = $meta['model']::query()
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query->where($meta['title'], 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"),
            ))
            ->when(array_key_exists('published', $validated) && $validated['published'] !== null && $meta['publish'] !== null, function (Builder $query) use ($validated, $meta): void {
                $published = (bool) $validated['published'];
                $meta['publish'] === 'status'
                    ? ($published ? $query->where('status', ArticleStatus::Published) : $query->where('status', '!=', ArticleStatus::Published))
                    : $query->where('is_published', $published);
            });

        $type === 'articles' ? $query->latest() : $query->orderBy('sort_order')->orderBy($meta['title']);

        $page = $query->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            $page->getCollection()->map(fn (Model $record): array => $this->summary($type, $record))->all(),
            meta: ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        );
    }

    /**
     * Formulario vacío para crear: campos y opciones.
     */
    public function schema(Request $request, string $type): JsonResponse
    {
        $meta = ContentRegistry::meta($type);
        Gate::authorize('create', $meta['model']);

        return ApiResponse::success([
            'type' => $type,
            'label' => $meta['label'],
            'singular' => $meta['singular'],
            'fields' => ContentRegistry::fields($type),
            'has_image' => $meta['image'] !== null,
        ]);
    }

    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('view', $record);

        return ApiResponse::success($this->detail($request, $type, $record));
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $meta = ContentRegistry::meta($type);
        Gate::authorize('create', $meta['model']);

        $validated = $request->validate(ContentRegistry::rules($type));
        ['attributes' => $attributes, 'relations' => $relations] = ContentRegistry::split($type, $validated);

        $record = DB::transaction(function () use ($meta, $attributes, $relations, $request): Model {
            /** @var Model $record */
            $record = new $meta['model'];

            if ($record instanceof Article) {
                $attributes['author_id'] ??= $request->user()->id;
                $attributes['status'] = ArticleStatus::Draft;
            } elseif ($meta['publish'] === 'flag') {
                // Nace oculto: se publica de forma explícita.
                $attributes['is_published'] = false;
            }

            $record->fill($attributes)->save();
            $this->syncRelations($record, $relations);

            return $record;
        });

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), ucfirst($meta['singular']).' creado.', 201);
    }

    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('update', $record);

        $validated = $request->validate(ContentRegistry::rules($type, $record));
        ['attributes' => $attributes, 'relations' => $relations] = ContentRegistry::split($type, $validated, $record);

        DB::transaction(function () use ($record, $attributes, $relations): void {
            $record->fill($attributes)->save();
            $this->syncRelations($record, $relations);
        });

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), 'Cambios guardados.');
    }

    public function publish(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        abort_if(ContentRegistry::meta($type)['publish'] === null, 404);
        Gate::authorize('publish', $record);

        $record instanceof Article
            ? $record->update(['status' => ArticleStatus::Published, 'published_at' => $record->published_at ?? now()])
            : $record->update(['is_published' => true]);

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), 'Publicado.');
    }

    public function unpublish(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        abort_if(ContentRegistry::meta($type)['publish'] === null, 404);
        Gate::authorize('publish', $record);

        $record instanceof Article
            ? $record->update(['status' => ArticleStatus::Draft])
            : $record->update(['is_published' => false]);

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), 'Despublicado.');
    }

    /**
     * Sube o reemplaza la imagen principal. La anterior se borra en el observer.
     */
    public function uploadImage(Request $request, string $type, int $id): JsonResponse
    {
        $meta = ContentRegistry::meta($type);
        abort_if($meta['image'] === null, 404);
        $record = $this->find($type, $id);
        Gate::authorize('update', $record);

        $request->validate([
            'image' => ['required', 'file', 'mimetypes:'.implode(',', ContentFields::IMAGE_TYPES), 'max:'.ContentFields::IMAGE_MAX_KB],
        ]);

        $file = $request->file('image');
        $path = $file->storeAs($meta['image_dir'], Str::random(40).'.'.$file->extension(), 'public');

        $record->update([$meta['image'] => $path]);

        return ApiResponse::success($this->detail($request, $type, $record->refresh()), 'Imagen actualizada.');
    }

    public function destroy(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->find($type, $id);
        Gate::authorize('delete', $record);

        $record->delete();

        return ApiResponse::success(null, 'Eliminado.');
    }

    private function find(string $type, int $id): Model
    {
        return ContentRegistry::meta($type)['model']::query()->findOrFail($id);
    }

    /**
     * @param  array<string, list<int>>  $relations
     */
    private function syncRelations(Model $record, array $relations): void
    {
        foreach ($relations as $relation => $ids) {
            $record->{$relation}()->sync($ids);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(string $type, Model $record): array
    {
        $meta = ContentRegistry::meta($type);
        $image = $meta['image'] ? $record->getAttribute($meta['image']) : null;

        return [
            'id' => $record->getKey(),
            'title' => (string) $record->getAttribute($meta['title']),
            'subtitle' => $meta['subtitle'] ? Str::limit(strip_tags((string) $record->getAttribute($meta['subtitle'])), 140) : null,
            'slug' => $record->getAttribute('slug'),
            'image_url' => $image ? Storage::disk('public')->url($image) : null,
            'published' => $meta['publish'] === null ? null : ContentRegistry::isPublished($record),
            'status_label' => $record instanceof Article ? $record->status->label() : null,
            'updated_at' => $record->getAttribute('updated_at')?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Request $request, string $type, Model $record): array
    {
        $meta = ContentRegistry::meta($type);
        $user = $request->user();

        return [
            ...$this->summary($type, $record),
            'type' => $type,
            'label' => $meta['label'],
            'singular' => $meta['singular'],
            'fields' => ContentRegistry::fields($type),
            'values' => ContentRegistry::values($type, $record),
            'has_image' => $meta['image'] !== null,
            'can_publish' => $meta['publish'] !== null,
            'abilities' => [
                'update' => $user->can('update', $record),
                'publish' => $meta['publish'] !== null && $user->can('publish', $record),
                'delete' => $user->can('delete', $record),
            ],
        ];
    }
}
