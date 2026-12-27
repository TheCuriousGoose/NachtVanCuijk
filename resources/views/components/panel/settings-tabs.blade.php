<x-panel.tabs label="Instellingen" :tabs="[
    'Algemeen' => [route('panel.settings.general'), request()->routeIs('panel.settings.general')],
    'Gebruikers en e-mail' => [route('panel.settings.index'), request()->routeIs('panel.settings.index', 'panel.users.*')],
]" />
