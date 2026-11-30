<?php

declare(strict_types=1);

return [
    'domain' => 'Gib einen Hostnamen wie www.example.com an, ohne https:// und Pfad.',
    'cookieDomain' => ':domain liegt nicht unter dieser Domain. Jede Domain des Projekts muss darunter liegen.',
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
    'scripts' => [
        'template' => 'Wähle eine Skriptvorlage.',
        'parameter' => 'Das sieht nicht richtig aus. Beispiel: :example',
        'unknownParameter' => 'Die Vorlage kennt diesen Parameter nicht.',
        'category' => 'Dieses Projekt hat keine Kategorie :category für den Dienst. Lege den Dienst zuerst von Hand an.',
    ],
    'clients' => [
        'hasProjects' => 'Verschiebe oder lösche zuerst die Projekte dieses Kunden.',
    ],
    'problems' => [
        'privacyPolicy' => 'Trage in den Einstellungen die Adresse der Datenschutzerklärung ein: Das Banner verlinkt sie.',
        'imprint' => 'Ein Text verlinkt {imprint}: Trage in den Einstellungen die Adresse des Impressums ein.',
        'tcfVendorList' => 'TCF ist an, aber es wurde noch keine Global Vendor List synchronisiert: php artisan tcf:sync ausführen.',
        'tcfVendors' => 'TCF ist an, aber keiner der gewählten Anbieter steht in der aktuellen Global Vendor List.',
        'tcfCountry' => 'TCF ist an: Wähle im TCF-Tab das Land des Publishers.',
        'tcfCmpList' => 'TCF ist an, aber die CMP-Liste von IAB wurde noch nicht synchronisiert: php artisan tcf:sync ausführen.',
        'tcfCmpUnlisted' => 'Die CMP-ID der Installation steht nicht auf der CMP-Liste von IAB: prüfe CRUMB_TCF_CMP_ID.',
        'tcfCmpDeleted' => 'IAB hat die CMP-ID der Installation von seiner CMP-Liste gelöscht: TCF lässt sich damit nicht veröffentlichen.',
        'tcfLayout' => 'TCF braucht das Modal-Layout, das die Seite bis zur Entscheidung abdeckt: Ändere es in der Gestaltung.',
        'tcfSettingsButton' => 'TCF braucht auf jeder Seite einen Weg zurück zu den Einstellungen: Schalte in der Gestaltung den Einstellungs-Button ein oder bestätige im TCF-Tab, dass jede Seite darauf verlinkt.',
        'tcfContrast' => 'TCF braucht für die Hauptbuttons einen Kontrast von mindestens 5:1: Wähle in der Gestaltung eine kräftigere Hauptfarbe.',
        'tcfCss' => 'TCF-Projekte können kein eigenes CSS verwenden, weil es verbergen könnte, was Besucher sehen müssen: Leere es in der Gestaltung.',
        'tcfGroupLink' => 'TCF mit einer Einwilligung für alle Subdomains braucht die Seite über die Seitengruppe: Trage ihren Link in den Einstellungen ein.',
        'tcfLoad' => 'Ein Dienst läuft nach TCF ohne TCF-Anbieter: Verknüpfe ihn im TCF-Tab mit seinem Anbieter oder lass ihn auf seine Kategorie warten.',
        'consentModeAdvanced' => 'Der erweiterte Consent Mode startet jeden Dienst mit Consent-Mode-Signalen vor der Einwilligung, und nur Google-Tags antworten mit cookielosen Pings: Entferne die Signale bei den anderen Diensten oder nutze den einfachen Modus.',
    ],
    'tcf' => [
        'off' => 'TCF ist für diese Installation aus: Es braucht eine IAB-CMP-ID in CRUMB_TCF_CMP_ID.',
        'noVendorList' => 'Es wurde noch keine Global Vendor List synchronisiert: php artisan tcf:sync ausführen.',
        'unknownVendors' => 'Nicht in der aktuellen Global Vendor List: :ids.',
        'unknownAtps' => 'Nicht auf Googles Liste der Werbepartner außerhalb der Global Vendor List: :ids.',
        'lifted' => 'Diese Sperre wurde schon aufgehoben.',
        'noVendors' => 'Wähle mindestens einen Anbieter.',
        'country' => 'Wähle das Land, dessen Recht für den Publisher gilt.',
        'service' => 'Dieser Dienst gehört nicht zu diesem Projekt.',
        'serviceVendor' => 'Ein Dienst kann nur zu einem gewählten Anbieter gehören.',
        'stale' => 'Jemand anderes hat diese Einstellungen inzwischen gespeichert. Neu laden und noch einmal versuchen.',
    ],
    'environments' => [
        'nested' => 'Eine Testumgebung gehört zur Produktion, nicht zu einer anderen Testumgebung.',
        'taken' => 'Dieses Projekt hat schon eine Testumgebung mit diesem Namen.',
    ],
    'publishing' => [
        'nothingPending' => 'Diese Veröffentlichung wartet nicht mehr auf Freigabe.',
        'blocked' => 'Behebe zuerst, was die Veröffentlichung blockiert.',
    ],
];
