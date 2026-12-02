<?php

declare(strict_types=1);

return [

    'people' => [
        'title' => 'People',
        // Order is the column order in the file.
        'columns' => [
            'name' => 'Name',
            'email' => 'Email',
            'role' => 'Role',
            'status' => 'Status',
            'kind' => 'Type',
            'joined' => 'Joined',
            'expires' => 'Invitation expires',
        ],
        'states' => [
            'active' => 'Active',
            'pending' => 'Invited',
            'expired' => 'Expired',
        ],
        'kinds' => [
            'user' => 'Account',
            'invite' => 'Invitation',
        ],
    ],

    'consent' => [
        'title' => 'Consent records: :name',
        // Order is the column order in the file.
        'columns' => [
            'recorded' => 'Recorded at (UTC)',
            'consentId' => 'Consent ID',
            'project' => 'Project',
            'version' => 'Config version',
            'mode' => 'Mode',
            'region' => 'Region',
            'gpc' => 'GPC',
            'accepted' => 'Accepted',
            'rejected' => 'Rejected',
            'tcString' => 'TC string',
            'acString' => 'AC string',
            'network' => 'Network',
            'browser' => 'Browser',
            'variant' => 'Experiment variant',
            'services' => 'Accepted services in rejected categories',
        ],
        'yes' => 'yes',
        'no' => 'no',
    ],

];
