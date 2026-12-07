<?php

namespace App\Services\Admin;

use App\Enums\ArticleStatus;
use App\Enums\CategoryType;
use App\Enums\ProductStatus;
use App\Enums\ServiceGroup;
use App\Filament\Support\ContentFields;
use App\Models\Article;
use App\Models\Category;
use App\Models\Industry;
use App\Models\Product;
use App\Models\Service;
use App\Models\Solution;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Describe cada tipo de contenido para la app móvil: campos del formulario,
 * reglas de validación, imagen y forma de publicar. Refleja los formularios
 * de los recursos de Filament para que ambos editen lo mismo.
 *
 * Tipos de campo: text, textarea, markdown, select, multiselect, boolean,
 * number, datetime, list (textos) y highlights (título + descripción).
 */
final class ContentRegistry
{
    public const TYPES = ['products', 'services', 'solutions', 'industries', 'categories', 'articles'];

    /**
     * @return array{model: class-string<Model>, label: string, singular: string, title: string, subtitle: ?string, image: ?string, image_dir: ?string, publish: ?string, icon: string}
     */
    public static function meta(string $type): array
    {
        return match ($type) {
            'products' => ['model' => Product::class, 'label' => 'Productos', 'singular' => 'producto', 'title' => 'name', 'subtitle' => 'tagline', 'image' => 'image', 'image_dir' => 'products', 'publish' => 'flag', 'icon' => 'cube'],
            'services' => ['model' => Service::class, 'label' => 'Servicios', 'singular' => 'servicio', 'title' => 'name', 'subtitle' => 'summary', 'image' => 'image', 'image_dir' => 'services', 'publish' => 'flag', 'icon' => 'construct'],
            'solutions' => ['model' => Solution::class, 'label' => 'Soluciones', 'singular' => 'solución', 'title' => 'name', 'subtitle' => 'summary', 'image' => 'image', 'image_dir' => 'solutions', 'publish' => 'flag', 'icon' => 'bulb'],
            'industries' => ['model' => Industry::class, 'label' => 'Industrias', 'singular' => 'industria', 'title' => 'name', 'subtitle' => 'summary', 'image' => 'image', 'image_dir' => 'industries', 'publish' => 'flag', 'icon' => 'business'],
            'categories' => ['model' => Category::class, 'label' => 'Categorías', 'singular' => 'categoría', 'title' => 'name', 'subtitle' => 'description', 'image' => null, 'image_dir' => null, 'publish' => null, 'icon' => 'pricetags'],
            'articles' => ['model' => Article::class, 'label' => 'Artículos', 'singular' => 'artículo', 'title' => 'title', 'subtitle' => 'excerpt', 'image' => 'cover_image', 'image_dir' => 'articles', 'publish' => 'status', 'icon' => 'newspaper'],
            default => abort(404),
        };
    }

    /**
     * Campos editables del tipo, en el orden del formulario.
     *
     * @return list<array{key: string, label: string, type: string, required?: bool, max?: int, help?: string, options?: list<array{value: string|int, label: string}>}>
     */
    public static function fields(string $type): array
    {
        $title = self::meta($type)['title'];
        $titleLabel = $title === 'title' ? 'Título' : 'Nombre';

        $common = [
            ['key' => $title, 'label' => $titleLabel, 'type' => 'text', 'required' => true, 'max' => 160],
            ['key' => 'slug', 'label' => 'Slug (URL)', 'type' => 'text', 'required' => true, 'max' => 180, 'help' => 'Minúsculas, números y guiones. Cambiarlo modifica la URL pública.'],
        ];

        $seo = [
            ['key' => 'seo.title', 'label' => 'SEO title', 'type' => 'text', 'max' => 70],
            ['key' => 'seo.description', 'label' => 'SEO description', 'type' => 'textarea', 'max' => 160],
        ];

        $order = ['key' => 'sort_order', 'label' => 'Orden de aparición', 'type' => 'number'];

        return match ($type) {
            'products' => [
                ...$common,
                ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'select', 'options' => self::categoryOptions(CategoryType::Product)],
                ['key' => 'status', 'label' => 'Estado del producto', 'type' => 'select', 'required' => true, 'options' => self::enumOptions(ProductStatus::class)],
                ['key' => 'tagline', 'label' => 'Frase corta', 'type' => 'text', 'required' => true, 'max' => 255],
                ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea', 'required' => true, 'max' => 2000],
                ['key' => 'body', 'label' => 'Descripción detallada (Markdown)', 'type' => 'markdown', 'max' => 20000],
                ['key' => 'audience', 'label' => 'Para quién es', 'type' => 'textarea', 'max' => 1000],
                ['key' => 'features', 'label' => 'Funcionalidades', 'type' => 'list'],
                ['key' => 'problems', 'label' => 'Problemas que resuelve', 'type' => 'list'],
                ['key' => 'modules', 'label' => 'Módulos previstos', 'type' => 'highlights'],
                ['key' => 'is_featured', 'label' => 'Destacado en el inicio', 'type' => 'boolean'],
                $order,
                ...$seo,
            ],
            'services' => [
                ...$common,
                ['key' => 'group', 'label' => 'Grupo', 'type' => 'select', 'required' => true, 'options' => self::enumOptions(ServiceGroup::class)],
                ['key' => 'headline', 'label' => 'Titular', 'type' => 'text', 'max' => 255],
                ['key' => 'summary', 'label' => 'Resumen', 'type' => 'textarea', 'required' => true, 'max' => 500],
                ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea', 'max' => 2000],
                ['key' => 'body', 'label' => 'Descripción detallada (Markdown)', 'type' => 'markdown', 'max' => 20000],
                ['key' => 'benefits', 'label' => 'Beneficios', 'type' => 'highlights'],
                ['key' => 'includes', 'label' => 'Qué incluye', 'type' => 'list'],
                ['key' => 'ideal_for', 'label' => 'Ideal para', 'type' => 'list'],
                $order,
                ...$seo,
            ],
            'solutions' => [
                ...$common,
                ['key' => 'headline', 'label' => 'Titular', 'type' => 'text', 'max' => 255],
                ['key' => 'summary', 'label' => 'Resumen', 'type' => 'textarea', 'required' => true, 'max' => 500],
                ['key' => 'body', 'label' => 'Descripción detallada (Markdown)', 'type' => 'markdown', 'max' => 20000],
                ['key' => 'signals', 'label' => 'Señales de que la empresa tiene este problema', 'type' => 'list'],
                ['key' => 'approach', 'label' => 'Cómo lo abordamos', 'type' => 'highlights'],
                ['key' => 'outcomes', 'label' => 'Resultados esperados', 'type' => 'list'],
                ['key' => 'services', 'label' => 'Servicios relacionados', 'type' => 'multiselect', 'options' => self::modelOptions(Service::class, 'name')],
                ['key' => 'products', 'label' => 'Productos relacionados', 'type' => 'multiselect', 'options' => self::modelOptions(Product::class, 'name')],
                $order,
                ...$seo,
            ],
            'industries' => [
                ...$common,
                ['key' => 'summary', 'label' => 'Resumen', 'type' => 'textarea', 'required' => true, 'max' => 500],
                ['key' => 'challenges', 'label' => 'Retos de la industria', 'type' => 'list'],
                ['key' => 'applications', 'label' => 'Cómo aplicamos tecnología', 'type' => 'list'],
                ['key' => 'services', 'label' => 'Servicios relacionados', 'type' => 'multiselect', 'options' => self::modelOptions(Service::class, 'name')],
                ['key' => 'products', 'label' => 'Productos relacionados', 'type' => 'multiselect', 'options' => self::modelOptions(Product::class, 'name')],
                $order,
                ...$seo,
            ],
            'categories' => [
                ...$common,
                ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => self::enumOptions(CategoryType::class)],
                ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea', 'max' => 1000],
                $order,
            ],
            'articles' => [
                ...$common,
                ['key' => 'excerpt', 'label' => 'Resumen', 'type' => 'textarea', 'required' => true, 'max' => 500],
                ['key' => 'body', 'label' => 'Contenido (Markdown)', 'type' => 'markdown', 'required' => true, 'max' => 100000],
                ['key' => 'author_id', 'label' => 'Autor', 'type' => 'select', 'options' => self::modelOptions(User::class, 'name')],
                ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'select', 'options' => self::categoryOptions(CategoryType::Article)],
                ['key' => 'published_at', 'label' => 'Fecha de publicación', 'type' => 'datetime'],
                ...$seo,
            ],
            default => abort(404),
        };
    }

    /**
     * Reglas de validación a partir de los campos. Al editar todo es opcional
     * (`sometimes`); los requeridos no pueden quedar vacíos si se envían.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $type, ?Model $record = null): array
    {
        $meta = self::meta($type);
        $table = (new $meta['model'])->getTable();
        $rules = [];

        foreach (self::fields($type) as $field) {
            $key = $field['key'];
            $presence = $record === null && ($field['required'] ?? false) ? ['required'] : ['sometimes', ($field['required'] ?? false) ? 'required' : 'nullable'];
            $max = isset($field['max']) ? ['max:'.$field['max']] : [];

            $rules[$key] = match ($field['type']) {
                'text', 'textarea', 'markdown' => [...$presence, 'string', ...$max],
                'number' => [...$presence, 'integer', 'min:0', 'max:9999'],
                'boolean' => [...$presence, 'boolean'],
                'datetime' => [...$presence, 'date'],
                'select' => [...$presence, Rule::in(array_column($field['options'] ?? [], 'value'))],
                'multiselect', 'list', 'highlights' => [...$presence, 'array', 'max:50'],
                default => $presence,
            };

            if ($field['type'] === 'multiselect') {
                $rules[$key.'.*'] = ['integer', Rule::in(array_column($field['options'] ?? [], 'value'))];
            }
            if ($field['type'] === 'list') {
                $rules[$key.'.*'] = ['nullable', 'string', 'max:300'];
            }
            if ($field['type'] === 'highlights') {
                $rules[$key.'.*.title'] = ['required', 'string', 'max:120'];
                $rules[$key.'.*.description'] = ['required', 'string', 'max:500'];
            }
        }

        $rules['slug'][] = 'regex:'.ContentFields::SLUG_PATTERN;
        $rules['slug'][] = Rule::unique($table, 'slug')->ignore($record?->getKey());

        return $rules;
    }

    /**
     * Valores actuales del registro con la forma de los campos.
     *
     * @return array<string, mixed>
     */
    public static function values(string $type, Model $record): array
    {
        $values = [];

        foreach (self::fields($type) as $field) {
            $key = $field['key'];

            $values[$key] = match (true) {
                str_starts_with($key, 'seo.') => $record->getAttribute('seo')[substr($key, 4)] ?? null,
                $field['type'] === 'multiselect' => $record->{$key}()->pluck($record->{$key}()->getRelated()->getQualifiedKeyName())->map(fn ($id): int => (int) $id)->all(),
                $field['type'] === 'datetime' => $record->getAttribute($key)?->toIso8601String(),
                $field['type'] === 'list', $field['type'] === 'highlights' => array_values($record->getAttribute($key) ?? []),
                default => self::scalar($record->getAttribute($key)),
            };
        }

        return $values;
    }

    /**
     * Separa los datos validados en atributos del modelo y relaciones a sincronizar.
     *
     * @param  array<string, mixed>  $validated
     * @return array{attributes: array<string, mixed>, relations: array<string, list<int>>}
     */
    public static function split(string $type, array $validated, ?Model $record = null): array
    {
        $attributes = [];
        $relations = [];
        $seo = $record?->getAttribute('seo') ?? [];
        $touchesSeo = false;

        foreach (self::fields($type) as $field) {
            $key = $field['key'];

            if (str_starts_with($key, 'seo.')) {
                if (array_key_exists('seo', $validated) && is_array($validated['seo']) && array_key_exists(substr($key, 4), $validated['seo'])) {
                    $seo[substr($key, 4)] = $validated['seo'][substr($key, 4)];
                    $touchesSeo = true;
                }

                continue;
            }

            if (! array_key_exists($key, $validated)) {
                continue;
            }

            if ($field['type'] === 'multiselect') {
                $relations[$key] = array_map('intval', $validated[$key] ?? []);

                continue;
            }

            $attributes[$key] = match ($field['type']) {
                'list' => array_values(array_filter(array_map(fn (?string $item): string => trim((string) $item), $validated[$key] ?? []), fn (string $item): bool => $item !== '')),
                'highlights' => array_values($validated[$key] ?? []),
                'boolean' => (bool) $validated[$key],
                default => $validated[$key],
            };
        }

        if ($touchesSeo) {
            $attributes['seo'] = $seo;
        }

        return ['attributes' => $attributes, 'relations' => $relations];
    }

    public static function isPublished(Model $record): bool
    {
        return $record instanceof Article
            ? $record->status === ArticleStatus::Published
            : (bool) $record->getAttribute('is_published');
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @return list<array{value: string, label: string}>
     */
    private static function enumOptions(string $enum): array
    {
        return array_map(fn (BackedEnum $case): array => [
            'value' => (string) $case->value,
            'label' => method_exists($case, 'label') ? $case->label() : (string) $case->value,
        ], $enum::cases());
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private static function categoryOptions(CategoryType $type): array
    {
        return Category::query()->where('type', $type)->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category): array => ['value' => $category->id, 'label' => $category->name])
            ->all();
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<array{value: int, label: string}>
     */
    private static function modelOptions(string $model, string $labelColumn): array
    {
        return $model::query()->orderBy($labelColumn)->get(['id', $labelColumn])
            ->map(fn (Model $record): array => ['value' => (int) $record->getKey(), 'label' => (string) $record->getAttribute($labelColumn)])
            ->all();
    }
}
