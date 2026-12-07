<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SettingKey;
use App\Enums\SiteMode;
use App\Filament\Support\ContentFields;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Settings\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Configuración global del sitio desde la app (solo con `settings.manage`).
 * Usa SiteSettings, que valida, audita y revalida el frontend.
 */
class SettingsController extends Controller
{
    public function show(SiteSettings $settings): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success($this->payload($settings));
    }

    public function update(Request $request, SiteSettings $settings): JsonResponse
    {
        Gate::authorize('settings.manage');

        $input = $request->validate([
            'values' => ['required', 'array'],
        ])['values'];

        // Las imágenes se cambian con su propio endpoint de subida.
        $imageKeys = collect(SettingKey::cases())->filter(fn (SettingKey $key): bool => $key->type() === 'image')->map->value->all();
        $changed = $settings->update(array_diff_key($input, array_flip($imageKeys)));

        return ApiResponse::success($this->payload($settings), $changed === [] ? 'Sin cambios.' : 'Configuración guardada.');
    }

    public function uploadImage(Request $request, SiteSettings $settings, string $key): JsonResponse
    {
        Gate::authorize('settings.manage');
        $setting = SettingKey::tryFrom($key);
        abort_if($setting === null || $setting->type() !== 'image', 404);

        $request->validate([
            'image' => ['required', 'file', 'mimetypes:'.implode(',', ContentFields::IMAGE_TYPES), 'max:'.ContentFields::IMAGE_MAX_KB],
        ]);

        $file = $request->file('image');
        $path = $file->storeAs('branding', Str::random(40).'.'.$file->extension(), 'public');
        $settings->update([$setting->value => $path]);

        return ApiResponse::success($this->payload($settings), 'Imagen actualizada.');
    }

    /**
     * Secciones con sus campos, en el mismo orden que la página del panel.
     *
     * @return list<array<string, mixed>>
     */
    private function payload(SiteSettings $settings): array
    {
        $values = $settings->all();
        $sections = [];

        foreach (collect(SettingKey::cases())->groupBy(fn (SettingKey $key) => $key->group()) as $group => $keys) {
            $sections[] = [
                'group' => $group,
                'label' => SettingKey::groupLabel($group),
                'description' => match ($group) {
                    'notifications' => 'Privado: nunca se publica en el sitio ni en la API.',
                    'status' => 'Fuera de "En línea", todas las páginas del sitio muestran solo el aviso elegido.',
                    default => null,
                },
                'fields' => $keys->map(fn (SettingKey $key): array => [
                    'key' => $key->value,
                    'label' => $key->label(),
                    'type' => $key->type(),
                    'value' => $key === SettingKey::SiteMode ? $settings->siteMode()->value : $values[$key->value],
                    'image_url' => $key->type() === 'image' && $values[$key->value] ? Storage::disk('public')->url($values[$key->value]) : null,
                    'options' => $key === SettingKey::SiteMode
                        ? array_map(fn (SiteMode $mode): array => ['value' => $mode->value, 'label' => $mode->label(), 'color' => $mode->getColor()], SiteMode::cases())
                        : null,
                ])->values()->all(),
            ];
        }

        return $sections;
    }
}
