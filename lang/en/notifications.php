<?php

declare(strict_types=1);

return [

    'channels' => [
        'mail' => 'Email',
        'sms' => 'SMS',
    ],

    'events' => [
        'password_changed' => 'Your password was changed.',
        'email_changed' => 'The email address on your account was changed.',
        'two_factor_enabled' => 'Two-factor authentication was turned on.',
        'two_factor_disabled' => 'Two-factor authentication was turned off.',
        'backup_codes_regenerated' => 'Your two-factor backup codes were replaced.',
        'token_created' => 'An API access token was created for your account.',
    ],

    'security' => [
        'title' => 'Security alert on :app',
        'where' => 'From :device, IP :ip.',
        'action' => 'Review your security settings',
        'disclaimer' => 'If this was you, nothing needs doing.',
        'sms_tail' => 'If this was not you, secure your account now.',
    ],

    'inviteAccepted' => [
        'title' => 'Invitation accepted',
        'body' => ':name (:email) accepted your invitation.',
        'action' => 'See the team',
    ],

    'scanViolations' => [
        'title' => 'Set before consent on :project',
        'body' => '{1} The latest scan of :project found :count cookie, storage key or request before consent that is not a necessary service.|[2,*] The latest scan of :project found :count cookies, storage keys or requests before consent that are not necessary services.',
        'action' => 'See the findings',
    ],

    'scanReport' => [
        'title' => 'Your weekly scan report',
        'intro' => 'The latest scan of each project you follow:',
        'clean' => ':project: nothing set before consent.',
        'violations' => '{1} :project: :count thing set before consent.|[2,*] :project: :count things set before consent.',
        'never' => ':project: not scanned yet.',
        'open' => 'Open the report',
        'outro' => 'Each report opens without signing in for 30 days, so you can pass it on. Change or stop this email on the project\'s scans.',
    ],

    'phone' => [
        'code' => ':code is your :app verification code.',
        'invalid' => 'Enter the number in international format, starting with a plus and the country code.',
        'invalid_code' => 'That code is not right, or it has expired. Ask for a new one.',
        'too_soon' => 'Wait :seconds more seconds before asking for another code.',
    ],

];
