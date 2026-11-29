___TERMS_OF_SERVICE___

By creating or modifying this file you agree to Google Tag Manager's Community
Template Gallery Developer Terms of Service available at
https://developers.google.com/tag-manager/gallery-tos (or such other URL as
Google may provide), as modified from time to time.


___INFO___

{
  "type": "TAG",
  "id": "cvt_temp_public_id",
  "version": 1,
  "securityGroups": [],
  "displayName": "crumb Consent Mode",
  "categories": [
    "UTILITY",
    "TAG_MANAGEMENT"
  ],
  "brand": {
    "id": "brand_dummy",
    "displayName": "crumb"
  },
  "description": "Sets Google Consent Mode v2 from the visitor's choices in the crumb cookie banner: denied defaults on Consent Initialization, an update for returning visitors, and an update after every change.",
  "containerContexts": [
    "WEB"
  ]
}


___TEMPLATE_PARAMETERS___

[
  {
    "type": "LABEL",
    "name": "intro",
    "displayName": "Fire this tag on the Consent Initialization - All Pages trigger. The crumb tag stays first in the page's head, above the Tag Manager snippet."
  },
  {
    "type": "CHECKBOX",
    "name": "advanced",
    "checkboxText": "Advanced Consent Mode",
    "simpleValueType": true,
    "defaultValue": false,
    "alwaysInSummary": true,
    "help": "Turn on when the crumb project uses advanced Consent Mode, or when Google tags in this container fire before a choice through their built-in consent checks. Sets ads_data_redaction, so Google Ads and Floodlight redact ad click identifiers while ad_storage is denied. url_passthrough stays off."
  },
  {
    "type": "GROUP",
    "name": "signals",
    "displayName": "Consent Mode signals",
    "groupStyle": "ZIPPY_OPEN",
    "help": "Each signal is granted when the visitor allowed the crumb category it follows. Defaults match crumb's service catalogue.",
    "subParams": [
      {
        "type": "SELECT",
        "name": "ad_storage",
        "displayName": "ad_storage",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "marketing",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "ad_user_data",
        "displayName": "ad_user_data",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "marketing",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "ad_personalization",
        "displayName": "ad_personalization",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "marketing",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "analytics_storage",
        "displayName": "analytics_storage",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "analytics",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "functionality_storage",
        "displayName": "functionality_storage",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "functional",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "personalization_storage",
        "displayName": "personalization_storage",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "functional",
        "alwaysInSummary": true
      },
      {
        "type": "SELECT",
        "name": "security_storage",
        "displayName": "security_storage",
        "macrosInSelect": false,
        "selectItems": [
          {
            "value": "necessary",
            "displayValue": "Necessary: always granted"
          },
          {
            "value": "functional",
            "displayValue": "Functional"
          },
          {
            "value": "analytics",
            "displayValue": "Analytics"
          },
          {
            "value": "marketing",
            "displayValue": "Marketing"
          },
          {
            "value": "none",
            "displayValue": "None: always denied"
          }
        ],
        "simpleValueType": true,
        "defaultValue": "necessary",
        "alwaysInSummary": true
      }
    ]
  }
]


___SANDBOXED_JS_FOR_WEB_TEMPLATE___

// Sets Google Consent Mode v2 from crumb's category choices. Runs on the
// Consent Initialization trigger, after the crumb loader in the page head.
const callInWindow = require('callInWindow');
const copyFromWindow = require('copyFromWindow');
const getType = require('getType');
const gtagSet = require('gtagSet');
const log = require('logToConsole');
const setDefaultConsentState = require('setDefaultConsentState');
const updateConsentState = require('updateConsentState');

const SIGNALS = [
  'ad_storage',
  'ad_user_data',
  'ad_personalization',
  'analytics_storage',
  'functionality_storage',
  'personalization_storage',
  'security_storage',
];

// The crumb category a signal follows, from the tag's fields.
const categoryOf = (signal) => data[signal] || 'none';

const defaults = {};
SIGNALS.forEach((signal) => {
  defaults[signal] = categoryOf(signal) === 'necessary' ? 'granted' : 'denied';
});
setDefaultConsentState(defaults);

// On TCF projects crumb's TCF module grants the ad signals from the TCF choices, so they are left to it.
const tcf = getType(copyFromWindow('__tcfapi')) === 'function';

// The signals for a crumb state: what crumb.state() returns and crumb:change carries.
const signalsFor = (state) => {
  const signals = {};
  SIGNALS.forEach((signal) => {
    if (tcf && signal.indexOf('ad_') === 0) return;
    const category = categoryOf(signal);
    signals[signal] = category === 'necessary' || state.choices[category] === true ? 'granted' : 'denied';
  });
  return signals;
};

const isState = (state) => getType(state) === 'object' && getType(state.choices) === 'object';

const onChange = (state) => {
  if (isState(state)) updateConsentState(signalsFor(state));
};

const state = callInWindow('crumb.state');

// Advanced Consent Mode, as the crumb project says or as the tag forces: Google tags run before a choice with
// their signals denied, so ad click identifiers are redacted while ad_storage is denied. crumb never sets url_passthrough.
if (data.advanced === true || (isState(state) && state.consentMode === 'advanced')) {
  gtagSet('ads_data_redaction', true);
}

if (isState(state)) {
  // A returning visitor, or a region where crumb preselects categories.
  const signals = signalsFor(state);
  if (SIGNALS.some((signal) => signals[signal] !== undefined && signals[signal] !== defaults[signal])) {
    updateConsentState(signals);
  }
  callInWindow('crumb.onChange', onChange);
} else {
  log('crumb Consent Mode: window.crumb is missing. Put the crumb tag first in the page head, above the Tag Manager snippet.');
}

data.gtmOnSuccess();


___WEB_PERMISSIONS___

[
  {
    "instance": {
      "key": {
        "publicId": "logging",
        "versionId": "1"
      },
      "param": [
        {
          "key": "environments",
          "value": {
            "type": 1,
            "string": "debug"
          }
        }
      ]
    },
    "isRequired": true
  },
  {
    "instance": {
      "key": {
        "publicId": "access_globals",
        "versionId": "1"
      },
      "param": [
        {
          "key": "keys",
          "value": {
            "type": 2,
            "listItem": [
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "key"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  },
                  {
                    "type": 1,
                    "string": "execute"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "crumb.state"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "key"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  },
                  {
                    "type": 1,
                    "string": "execute"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "crumb.onChange"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "key"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  },
                  {
                    "type": 1,
                    "string": "execute"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "__tcfapi"
                  },
                  {
                    "type": 8,
                    "boolean": true
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": false
                  }
                ]
              }
            ]
          }
        }
      ]
    },
    "clientAnnotations": {
      "isEditedByUser": true
    },
    "isRequired": true
  },
  {
    "instance": {
      "key": {
        "publicId": "write_data_layer",
        "versionId": "1"
      },
      "param": [
        {
          "key": "keyPatterns",
          "value": {
            "type": 2,
            "listItem": [
              {
                "type": 1,
                "string": "ads_data_redaction"
              }
            ]
          }
        }
      ]
    },
    "clientAnnotations": {
      "isEditedByUser": true
    },
    "isRequired": true
  },
  {
    "instance": {
      "key": {
        "publicId": "access_consent",
        "versionId": "1"
      },
      "param": [
        {
          "key": "consentTypes",
          "value": {
            "type": 2,
            "listItem": [
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "ad_storage"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "ad_user_data"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "ad_personalization"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "analytics_storage"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "functionality_storage"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "personalization_storage"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              },
              {
                "type": 3,
                "mapKey": [
                  {
                    "type": 1,
                    "string": "consentType"
                  },
                  {
                    "type": 1,
                    "string": "read"
                  },
                  {
                    "type": 1,
                    "string": "write"
                  }
                ],
                "mapValue": [
                  {
                    "type": 1,
                    "string": "security_storage"
                  },
                  {
                    "type": 8,
                    "boolean": false
                  },
                  {
                    "type": 8,
                    "boolean": true
                  }
                ]
              }
            ]
          }
        }
      ]
    },
    "clientAnnotations": {
      "isEditedByUser": true
    },
    "isRequired": true
  }
]


___TESTS___

scenarios:
- name: A new visitor gets denied defaults and no update
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', (path) => path === 'crumb.state' ? state({}) : undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('updateConsentState').wasNotCalled();
    assertApi('gtmOnSuccess').wasCalled();
- name: A returning visitor's choices update the signals at once
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', (path) => path === 'crumb.state' ? state({ analytics: true }) : undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('updateConsentState').wasCalledWith({
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'granted',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    });
- name: A change in the banner sends an update
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    let listener;
    mock('callInWindow', (path, callback) => {
      if (path === 'crumb.state') return state({});
      if (path === 'crumb.onChange') listener = callback;
    });
    runCode(mockData);
    assertThat(listener).isFunction();
    listener(state({ functional: true, marketing: true }));
    assertApi('updateConsentState').wasCalledWith({
      ad_storage: 'granted',
      ad_user_data: 'granted',
      ad_personalization: 'granted',
      analytics_storage: 'denied',
      functionality_storage: 'granted',
      personalization_storage: 'granted',
      security_storage: 'granted',
    });
- name: On a TCF project the ad signals are left to crumb's TCF module
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('copyFromWindow', (key) => key === '__tcfapi' ? (() => {}) : undefined);
    mock('callInWindow', (path) => path === 'crumb.state' ? state({ analytics: true, marketing: true }) : undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('updateConsentState').wasCalledWith({
      analytics_storage: 'granted',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    });
- name: A signal follows the category picked in its field
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', (path) => path === 'crumb.state' ? state({ marketing: true }) : undefined);
    runCode({ ad_storage: 'marketing', ad_user_data: 'none', ad_personalization: 'marketing', analytics_storage: 'analytics', functionality_storage: 'necessary', personalization_storage: 'marketing', security_storage: 'necessary' });
    assertApi('setDefaultConsentState').wasCalledWith({
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'granted',
      personalization_storage: 'denied',
      security_storage: 'granted',
    });
    assertApi('updateConsentState').wasCalledWith({
      ad_storage: 'granted',
      ad_user_data: 'denied',
      ad_personalization: 'granted',
      analytics_storage: 'denied',
      functionality_storage: 'granted',
      personalization_storage: 'granted',
      security_storage: 'granted',
    });
- name: Without crumb on the page only the defaults are set
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', () => undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('updateConsentState').wasNotCalled();
    assertApi('gtmOnSuccess').wasCalled();

- name: Basic Consent Mode sets no ads_data_redaction
  code: |-
    const mockData = {
      advanced: false,
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', (path) => path === 'crumb.state' ? state({}) : undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('gtagSet').wasNotCalled();
- name: Advanced Consent Mode sets ads_data_redaction with the denied defaults
  code: |-
    const mockData = {
      advanced: true,
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('callInWindow', (path) => path === 'crumb.state' ? state({}) : undefined);
    runCode(mockData);
    assertApi('setDefaultConsentState').wasCalledWith(denied);
    assertApi('gtagSet').wasCalledWith('ads_data_redaction', true);
    assertApi('updateConsentState').wasNotCalled();
    assertApi('gtmOnSuccess').wasCalled();
- name: The project's advanced Consent Mode sets ads_data_redaction without the checkbox
  code: |-
    const mockData = {
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const state = {
      consentId: null,
      choices: { functional: false, analytics: false, marketing: false },
      mode: 'opt-in',
      region: null,
      gpc: false,
      consentMode: 'advanced',
    };
    mock('callInWindow', (path) => path === 'crumb.state' ? state : undefined);
    runCode(mockData);
    assertApi('gtagSet').wasCalledWith('ads_data_redaction', true);
    assertApi('updateConsentState').wasNotCalled();
    assertApi('gtmOnSuccess').wasCalled();
- name: Advanced Consent Mode on a TCF project still leaves the ad signals to crumb's TCF module
  code: |-
    const mockData = {
      advanced: true,
      ad_storage: 'marketing',
      ad_user_data: 'marketing',
      ad_personalization: 'marketing',
      analytics_storage: 'analytics',
      functionality_storage: 'functional',
      personalization_storage: 'functional',
      security_storage: 'necessary',
    };
    const denied = {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    };
    const state = (choices) => ({
      consentId: null,
      choices: {
        functional: choices.functional === true,
        analytics: choices.analytics === true,
        marketing: choices.marketing === true,
      },
      mode: 'opt-in',
      region: null,
      gpc: false,
    });
    mock('copyFromWindow', (key) => key === '__tcfapi' ? (() => {}) : undefined);
    mock('callInWindow', (path) => path === 'crumb.state' ? state({ analytics: true, marketing: true }) : undefined);
    runCode(mockData);
    assertApi('gtagSet').wasCalledWith('ads_data_redaction', true);
    assertApi('updateConsentState').wasCalledWith({
      analytics_storage: 'granted',
      functionality_storage: 'denied',
      personalization_storage: 'denied',
      security_storage: 'granted',
    });

___NOTES___

crumb's Consent Mode template. Source and install steps: packages/gtm-template/README.md in the crumb repository.
