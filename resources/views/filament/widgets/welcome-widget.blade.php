<x-filament-widgets::widget class="adm-welcome-widget">
    <div class="adm-welcome">
        <div class="adm-welcome__glow" aria-hidden="true"></div>

        <div class="adm-welcome__main">
            <p class="adm-welcome__date">{{ $today }}</p>

            <h2 class="adm-welcome__title">
                {{ $greeting }}@if (filled($firstName)), <span class="adm-welcome__name">{{ $firstName }}</span>@endif
            </h2>

            <p class="adm-welcome__summary">
                @if ($pendingLeads === null)
                    Este es el resumen de tu sitio.
                @elseif ($pendingLeads === 0)
                    Todo al día: no hay prospectos nuevos sin contactar.
                @else
                    Tienes
                    @if ($pendingLeadsUrl)
                        <a href="{{ $pendingLeadsUrl }}" class="adm-welcome__highlight">{{ $pendingLeads }} {{ $pendingLeads === 1 ? 'prospecto nuevo' : 'prospectos nuevos' }}</a>
                    @else
                        <strong class="adm-welcome__highlight">{{ $pendingLeads }} {{ $pendingLeads === 1 ? 'prospecto nuevo' : 'prospectos nuevos' }}</strong>
                    @endif
                    sin contactar.
                @endif
            </p>

            @if (count($shortcuts) > 0)
                <nav class="adm-welcome__shortcuts" aria-label="Accesos rápidos">
                    @foreach ($shortcuts as $shortcut)
                        <a href="{{ $shortcut['url'] }}" class="adm-shortcut" wire:navigate>
                            <span class="adm-shortcut__icon">
                                <x-filament::icon :icon="$shortcut['icon']" class="adm-shortcut__svg" />
                            </span>
                            <span>{{ $shortcut['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

        <div class="adm-welcome__aside">
            @php($statusTag = $settingsUrl ? 'a' : 'div')
            <{{ $statusTag }}
                @if ($settingsUrl) href="{{ $settingsUrl }}" wire:navigate @endif
                class="adm-site-status adm-site-status--{{ $siteMode->getColor() }}"
            >
                <span class="adm-site-status__dot" aria-hidden="true"></span>
                <span class="adm-site-status__text">
                    <span class="adm-site-status__label">Sitio público</span>
                    <span class="adm-site-status__value">{{ $siteMode->getLabel() }}</span>
                </span>
                <x-filament::icon :icon="$siteMode->getIcon()" class="adm-site-status__icon" />
            </{{ $statusTag }}>
        </div>
    </div>
</x-filament-widgets::widget>
