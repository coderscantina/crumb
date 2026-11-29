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

    'approvalRequested' => [
        'title' => 'Version :version von :project freigeben',
        'body' => ':name bittet dich, Version :version des Banners von :project freizugeben. Auf der Website ändert sich nichts, bis du freigibst.',
        'action' => 'Änderungen ansehen',
    ],

    'approvalDecided' => [
        'approved' => [
            'title' => 'Version :version von :project ist live',
            'body' => ':name hat Version :version von :project freigegeben. Die Websites übernehmen sie innerhalb weniger Minuten.',
        ],
        'declined' => [
            'title' => 'Version :version von :project wurde abgelehnt',
            'body' => ':name hat Version :version von :project abgelehnt. Auf der Website hat sich nichts geändert.',
            'reason' => ':name hat diese Begründung angegeben:',
        ],
        'action' => 'Projekt öffnen',
    ],

    'publishedWithoutApproval' => [
        'title' => 'Version :version von :project ist live',
        'body' => 'Version :version von :project ging ohne deine Freigabe live, weil sie nichts enthält, das Besucher bemerken würden. Die veröffentlichten Dateien wurden auf den neuesten Stand gebracht.',
        'action' => 'Projekt öffnen',
    ],

    'scanReport' => [
        'title' => 'Dein wöchentlicher Scan-Bericht',
        'intro' => 'Der letzte Scan jedes Projekts, dem du folgst:',
        'clean' => ':project: nichts vor der Einwilligung gesetzt.',
        'violations' => '{1} :project: :count Eintrag vor der Einwilligung gesetzt.|[2,*] :project: :count Einträge vor der Einwilligung gesetzt.',
        'never' => ':project: noch nicht gescannt.',
        'open' => 'Bericht öffnen',
        'outro' => 'Jeder Bericht öffnet sich 30 Tage lang ohne Anmeldung, du kannst ihn also weitergeben. Ändern oder abbestellen kannst du diese E-Mail bei den Scans des Projekts.',
    ],

    'phone' => [
        'code' => ':code ist dein Bestätigungscode für :app.',
        'invalid' => 'Gib die Nummer international an, mit Pluszeichen und Ländervorwahl.',
        'invalid_code' => 'Der Code stimmt nicht oder ist abgelaufen. Fordere einen neuen an.',
        'too_soon' => 'Warte noch :seconds Sekunden, bevor du einen neuen Code anforderst.',
    ],

];
