{{-- Pie del sidebar: perfil, tema y cierre de sesión. Sustituye al menú de usuario de Filament. --}}
@if (filament()->auth()->check())
    <div class="adm-sidebar-footer">
        <a href="{{ filament()->getProfileUrl() }}" wire:navigate class="adm-footer-item" title="Mi perfil">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUserCircle" class="adm-footer-item__icon" />
            <span class="adm-footer-item__label" x-show="$store.sidebar.isOpen">Mi perfil</span>
        </a>

        <div class="adm-footer-theme" x-show="$store.sidebar.isOpen">
            <span class="adm-footer-theme__label">Tema</span>
            <x-filament-panels::theme-switcher />
        </div>

        <form method="post" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <button type="submit" class="adm-footer-item adm-footer-item--danger" title="Cerrar sesión">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowLeftOnRectangle" class="adm-footer-item__icon" />
                <span class="adm-footer-item__label" x-show="$store.sidebar.isOpen">Cerrar sesión</span>
            </button>
        </form>
    </div>
@endif
