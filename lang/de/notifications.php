<?php

declare(strict_types=1);

return [

    'channels' => [
        'mail' => 'E-Mail',
        'sms' => 'SMS',
    ],

    'events' => [
        'password_changed' => 'Dein Passwort wurde geändert.',
        'email_changed' => 'Die E-Mail-Adresse deines Kontos wurde geändert.',
        'two_factor_enabled' => 'Die Zwei-Faktor-Anmeldung wurde eingeschaltet.',
        'two_factor_disabled' => 'Die Zwei-Faktor-Anmeldung wurde ausgeschaltet.',
        'backup_codes_regenerated' => 'Deine Backup-Codes wurden ersetzt.',
        'token_created' => 'Für dein Konto wurde ein API-Zugangstoken erstellt.',
        'passkey_added' => 'Deinem Konto wurde ein Passkey hinzugefügt.',
    ],

    'security' => [
        'title' => 'Sicherheitshinweis zu :app',
        'where' => 'Von :device, IP :ip.',
        'action' => 'Sicherheitseinstellungen ansehen',
        'disclaimer' => 'Warst du das selbst, ist nichts zu tun.',
        'sms_tail' => 'Warst du das nicht, sichere dein Konto sofort.',
    ],

    'inviteAccepted' => [
        'title' => 'Einladung angenommen',
        'body' => ':name (:email) hat deine Einladung angenommen.',
        'action' => 'Team ansehen',
    ],

    'scanViolations' => [
        'title' => 'Vor der Einwilligung gesetzt auf :project',
        'body' => '{1} Der letzte Scan von :project hat :count Cookie, Speicherschlüssel oder Aufruf vor der Einwilligung gefunden, der kein notwendiger Dienst ist.|[2,*] Der letzte Scan von :project hat :count Cookies, Speicherschlüssel oder Aufrufe vor der Einwilligung gefunden, die keine notwendigen Dienste sind.',
        'action' => 'Ergebnisse ansehen',
    ],

    'phone' => [
        'code' => ':code ist dein Bestätigungscode für :app.',
        'invalid' => 'Gib die Nummer international an, mit Pluszeichen und Ländervorwahl.',
        'invalid_code' => 'Der Code stimmt nicht oder ist abgelaufen. Fordere einen neuen an.',
        'too_soon' => 'Warte noch :seconds Sekunden, bevor du einen neuen Code anforderst.',
    ],

];
