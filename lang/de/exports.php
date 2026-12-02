<?php

declare(strict_types=1);

return [

    'people' => [
        'title' => 'Personen',
        // Reihenfolge ist die Spaltenreihenfolge in der Datei.
        'columns' => [
            'name' => 'Name',
            'email' => 'E-Mail',
            'role' => 'Rolle',
            'status' => 'Status',
            'kind' => 'Typ',
            'joined' => 'Dabei seit',
            'expires' => 'Einladung läuft ab',
        ],
        'states' => [
            'active' => 'Aktiv',
            'pending' => 'Eingeladen',
            'expired' => 'Abgelaufen',
        ],
        'kinds' => [
            'user' => 'Konto',
            'invite' => 'Einladung',
        ],
    ],

    'consent' => [
        'title' => 'Einwilligungsnachweise: :name',
        // Order is the column order in the file.
        'columns' => [
            'recorded' => 'Erfasst am (UTC)',
            'consentId' => 'Einwilligungs-ID',
            'project' => 'Projekt',
            'version' => 'Konfigurationsversion',
            'mode' => 'Modus',
            'region' => 'Region',
            'gpc' => 'GPC',
            'accepted' => 'Angenommen',
            'rejected' => 'Abgelehnt',
            'tcString' => 'TC-String',
            'acString' => 'AC-String',
            'network' => 'Netzwerk',
            'browser' => 'Browser',
            'variant' => 'Experiment-Variante',
            'services' => 'Angenommene Dienste in abgelehnten Kategorien',
        ],
        'yes' => 'ja',
        'no' => 'nein',
    ],

];
