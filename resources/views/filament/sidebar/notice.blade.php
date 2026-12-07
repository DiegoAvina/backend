{{-- Tarjeta de aviso al final de la navegación: estado del sitio público. --}}
@php
    $siteMode = app(\App\Services\Settings\SiteSettings::class)->siteMode();
    $settingsUrl = \App\Filament\Pages\ManageSettings::canAccess() ? \App\Filament\Pages\ManageSettings::getUrl() : null;
@endphp

<div
    class="adm-notice adm-site-status--{{ $siteMode->getColor() }}"
    x-show="$store.sidebar.isOpen"
>
    <div class="adm-notice__shine" aria-hidden="true"></div>

    <div class="adm-notice__head">
        <span class="adm-notice__eyebrow">Sitio público</span>
        <span class="adm-site-status__dot" aria-hidden="true"></span>
    </div>

    <p class="adm-notice__title">{{ $siteMode->getLabel() }}</p>
    <p class="adm-notice__description">{{ $siteMode->getDescription() }}</p>

    <x-filament::icon :icon="$siteMode->getIcon()" class="adm-notice__art" />

    @if ($settingsUrl)
        <a href="{{ $settingsUrl }}" wire:navigate class="adm-notice__link">
            Cambiar modo
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ArrowRight" class="adm-notice__link-icon" />
        </a>
    @endif
</div>
