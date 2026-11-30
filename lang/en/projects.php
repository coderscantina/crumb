<?php

declare(strict_types=1);

return [
    'domain' => 'Enter a host name such as www.example.com, without https:// or a path.',
    'cookieDomain' => ':domain is not under this domain. Every domain of the project has to be.',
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
    'scripts' => [
        'template' => 'Pick a script template.',
        'parameter' => 'This does not look right. Example: :example',
        'unknownParameter' => 'The template has no such parameter.',
        'category' => 'This project has no :category category for the service. Add the service by hand first.',
    ],
    'clients' => [
        'hasProjects' => 'Move or delete this client\'s projects first.',
    ],
    'problems' => [
        'privacyPolicy' => 'Add the privacy policy URL in the settings: the banner links to it.',
        'imprint' => 'A text links to {imprint}: add the imprint URL in the settings.',
        'tcfVendorList' => 'TCF is on, but no Global Vendor List has been synced yet: run php artisan tcf:sync.',
        'tcfVendors' => 'TCF is on, but none of the selected vendors is in the current Global Vendor List.',
        'tcfCountry' => 'TCF is on: choose the publisher\'s country in the TCF tab.',
        'tcfCmpList' => 'TCF is on, but IAB\'s CMP list has not been synced yet: run php artisan tcf:sync.',
        'tcfCmpUnlisted' => 'The installation\'s CMP ID is not on IAB\'s CMP list: check CRUMB_TCF_CMP_ID.',
        'tcfCmpDeleted' => 'IAB has deleted the installation\'s CMP ID from its CMP list: TCF cannot be published with it.',
        'tcfLayout' => 'TCF needs the modal layout, which covers the page until the visitor chooses: change it in the theme.',
        'tcfSettingsButton' => 'TCF needs a way back to the settings on every page: turn on the settings button in the theme, or confirm in the TCF tab that every page links to them.',
        'tcfContrast' => 'TCF needs a contrast of at least 5:1 for the main buttons: pick a stronger primary colour in the theme.',
        'tcfCss' => 'TCF projects cannot use custom CSS, which could hide what visitors must see: empty it in the theme.',
        'tcfGroupLink' => 'TCF with consent shared across subdomains needs the page about the group of sites: add its link in the settings.',
        'tcfLoad' => 'A service runs governed by TCF without a TCF vendor: link it to its vendor in the TCF tab, or let it wait for its category.',
        'consentModeAdvanced' => 'Advanced Consent Mode runs every service with Consent Mode signals before consent, and only Google tags answer with cookieless pings: remove the signals from the other services, or use basic.',
    ],
    'tcf' => [
        'off' => 'TCF is off for this installation: it needs an IAB CMP ID in CRUMB_TCF_CMP_ID.',
        'noVendorList' => 'No Global Vendor List has been synced yet: run php artisan tcf:sync.',
        'unknownVendors' => 'Not in the current Global Vendor List: :ids.',
        'unknownAtps' => 'Not on Google\'s list of ad tech providers outside the Global Vendor List: :ids.',
        'lifted' => 'This suspension was lifted already.',
        'noVendors' => 'Select at least one vendor.',
        'country' => 'Choose the country whose law applies to the publisher.',
        'service' => 'That service is not part of this project.',
        'serviceVendor' => 'A service can only belong to a selected vendor.',
        'stale' => 'Someone else saved these settings meanwhile. Reload and try again.',
    ],
    'environments' => [
        'nested' => 'A test environment belongs to production, not to another test environment.',
        'taken' => 'This project already has a test environment with this name.',
    ],
    'publishing' => [
        'nothingPending' => 'This publish is no longer waiting for approval.',
        'blocked' => 'Fix what blocks the publish first.',
    ],
];
