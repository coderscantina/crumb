<?php

declare(strict_types=1);

return [
    'domain' => 'Gib einen Hostnamen wie www.example.com an, ohne https:// und Pfad.',
    'theme' => [
        'position' => 'Dieses Layout hat diese Position nicht.',
        'opaque' => 'Textfarben müssen deckend sein.',
        'contrast' => 'Text braucht mindestens 4,5:1 Kontrast zum Hintergrund; hier sind es :ratio:1.',
        'cssLoads' => 'Eigenes CSS darf nichts nachladen (gefunden: ":found").',
        'cssMotion' => 'Eigenes CSS darf nichts animieren: Das Banner zeigt keine Bewegung, wenn Besucher weniger davon wollen.',
    ],
    'policy' => [
        'optInOnly' => 'Der EWR, das Vereinigte Königreich und die Schweiz brauchen Opt-in (Entscheidung 0006).',
        'defaultOptOut' => 'Mit Opt-out als Standard braucht es Opt-in für EEA, UK und CH.',
    ],
    'texts' => [
        'unknown' => 'Es gibt keinen Text :path.',
        'locale' => 'Dieses Projekt nutzt diese Sprache nicht.',
    ],
    'categories' => [
        'taken' => 'Dieses Projekt hat schon eine Kategorie mit diesem Schlüssel.',
        'necessary' => 'Die notwendige Kategorie lässt sich nicht entfernen.',
        'inUse' => 'Verschiebe oder entferne zuerst die Dienste dieser Kategorie.',
    ],
    'services' => [
        'taken' => 'Dieses Projekt hat schon einen Dienst mit diesem Schlüssel.',
        'category' => 'Wähle eine Kategorie dieses Projekts.',
    ],
    'clients' => [
        'hasProjects' => 'Verschiebe oder lösche zuerst die Projekte dieses Kunden.',
    ],
    'problems' => [
        'privacyPolicy' => 'Trage in den Einstellungen die Adresse der Datenschutzerklärung ein: Das Banner verlinkt sie.',
        'imprint' => 'Ein Text verlinkt {imprint}: Trage in den Einstellungen die Adresse des Impressums ein.',
    ],
    'publishing' => [
        'nothingPending' => 'Diese Veröffentlichung wartet nicht mehr auf Freigabe.',
        'blocked' => 'Behebe zuerst, was die Veröffentlichung blockiert.',
    ],
];
