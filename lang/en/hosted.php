<?php

declare(strict_types=1);

return [

    'signup' => [
        'invalid' => 'This signup link is not valid any more.',
        'emailMismatch' => 'This signup link is for another email address. Sign out first.',
        'signInFirst' => 'An account with this email address exists. Sign in first, then open the link again.',
    ],

    'dpa' => [
        'required' => 'Your team has to accept the data processing agreement first.',
    ],

    'limits' => [
        'projects' => 'A team on hosted crumb has up to :limit projects. Delete one or ask us for more.',
    ],

    'mail' => [
        'subject' => 'Your :app team is ready to set up',
        'line' => 'You can now create your agency\'s team on :app.',
        'action' => 'Create your team',
        'expires' => 'The link works once and until :date.',
    ],

];
