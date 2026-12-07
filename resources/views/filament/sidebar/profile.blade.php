{{-- Tarjeta de perfil al inicio del sidebar. --}}
@php
    $user = filament()->auth()->user();
    $roleName = $user?->getRoleNames()->first();
    $role = $roleName ? \App\Enums\UserRole::tryFrom($roleName) : null;
@endphp

@if ($user)
    <a
        href="{{ filament()->getProfileUrl() }}"
        wire:navigate
        class="adm-profile"
        title="{{ filament()->getUserName($user) }}"
    >
        <span class="adm-profile__avatar">
            <x-filament-panels::avatar.user :user="$user" loading="lazy" />
            <span class="adm-profile__online" aria-hidden="true"></span>
        </span>

        <span class="adm-profile__text" x-show="$store.sidebar.isOpen">
            <span class="adm-profile__name">{{ filament()->getUserName($user) }}</span>
            <span class="adm-profile__email">{{ $user->email }}</span>
            @if ($role)
                <span class="adm-profile__role">{{ $role->getLabel() }}</span>
            @endif
        </span>
    </a>
@endif
