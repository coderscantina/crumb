<?php

declare(strict_types=1);

return [
    'domain' => 'Enter a host name such as www.example.com, without https:// or a path.',
    'theme' => [
        'position' => 'This layout does not have that position.',
        'opaque' => 'Text colours must be opaque.',
        'contrast' => 'Text needs a contrast of at least 4.5:1 against the background; this is :ratio:1.',
        'cssLoads' => 'Custom CSS may not load anything (found ":found").',
        'cssMotion' => 'Custom CSS may not animate: the banner shows no motion to visitors who ask for less.',
    ],
    'policy' => [
        'optInOnly' => 'The EEA, the UK and Switzerland need opt-in (decision 0006).',
        'defaultOptOut' => 'With opt-out as the default, add opt-in overrides for EEA, UK and CH.',
    ],
    'texts' => [
        'unknown' => 'There is no text called :path.',
        'locale' => 'This project does not use that locale.',
    ],
    'categories' => [
        'taken' => 'This project already has a category with that key.',
        'necessary' => 'The necessary category cannot be removed.',
        'inUse' => 'Move or remove the services in this category first.',
    ],
    'services' => [
        'taken' => 'This project already has a service with that key.',
        'category' => 'Pick a category of this project.',
    ],
    'clients' => [
        'hasProjects' => 'Move or delete this client\'s projects first.',
    ],
    'problems' => [
        'privacyPolicy' => 'Add the privacy policy URL in the settings: the banner links to it.',
        'imprint' => 'A text links to {imprint}: add the imprint URL in the settings.',
    ],
    'publishing' => [
        'nothingPending' => 'This publish is no longer waiting for approval.',
        'blocked' => 'Fix what blocks the publish first.',
    ],
];
