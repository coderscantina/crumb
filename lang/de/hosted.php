<?php

declare(strict_types=1);

return [

    'signup' => [
        'invalid' => 'Dieser Anmeldelink ist nicht mehr gültig.',
        'emailMismatch' => 'Dieser Anmeldelink gehört zu einer anderen E-Mail-Adresse. Melde dich zuerst ab.',
        'signInFirst' => 'Für diese E-Mail-Adresse gibt es schon ein Konto. Melde dich an und öffne den Link dann noch einmal.',
    ],

    'dpa' => [
        'required' => 'Dein Team muss zuerst den Auftragsverarbeitungsvertrag annehmen.',
    ],

    'limits' => [
        'projects' => 'Ein Team auf dem gehosteten crumb hat bis zu :limit Projekte. Lösche eines oder frag uns nach mehr.',
    ],

    'mail' => [
        'subject' => 'Dein Team auf :app ist bereit',
        'line' => 'Du kannst jetzt das Team deiner Agentur auf :app anlegen.',
        'action' => 'Team anlegen',
        'expires' => 'Der Link funktioniert einmal und bis :date.',
    ],

];
