# Managed scripts

A managed script is a tag crumb hosts for a project. The agency picks a template for a common service and fills its parameters, such as the GA4 measurement ID; crumb loads the tag on the site once the visitor accepts the category of its service. The site carries nothing but the crumb snippet. The wire format is `scripts` in the [published config](contracts/consent-model.md#managed-scripts); the choices behind it are in [0020](decisions/0020-managed-scripts-and-cookie-information.md).

## How it runs

- In the admin, a managed script is added from the catalogue dialog that the Services and the Scripts section of a project share: pick the service, leave "Let crumb load the tag" on and fill the ID, which is checked against the template's pattern while it is typed. Adding one adds the template's catalogue service to the project when it is not there yet, with its hosts, cookies and Consent Mode signals, in the catalogue's category or the one picked in the dialog. The Services section shows for every service whether crumb loads its tag or the site marks it with `data-crumb`; the Scripts section lists the managed tags alone. The service is edited like any other, so the agency can move it to another category.
- Publishing renders every managed script from its template and parameters into the config. A script whose template is gone, or whose stored parameters no longer fit it, is left out.
- The runtime adds a script to the page when its service runs and never before ([runtime](../packages/runtime/README.md#behaviour)): once its category is accepted, or on TCF projects after any choice for a service with `load: "tcf"`, or from page start under advanced Consent Mode for a service that lists Consent Mode signals ([load modes](contracts/consent-model.md#load-modes)). crumb pushes the denied Consent Mode default when the page starts and the update before it adds a tag. [Google tags](#google-tags) has what each Google template does in each mode.
- Deleting a managed script keeps its service. Deleting the service deletes its managed scripts.

## Template format

One JSON file per template in `resources/catalog/scripts/`, read by `App\Support\ScriptTemplates`:

```json
{
  "key": "google-analytics",
  "name": "Google Analytics 4",
  "service": "google-analytics",
  "source": "https://developers.google.com/tag-platform/security/guides/consent",
  "note": "Shown under the form in the admin. Optional.",
  "parameters": [
    { "key": "measurementId", "label": "Measurement ID", "pattern": "^G-[A-Z0-9]{4,16}$", "example": "G-XXXXXXXXXX" }
  ],
  "scripts": [
    { "src": "https://www.googletagmanager.com/gtag/js?id={{measurementId}}" },
    { "inline": "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{measurementId}}');" }
  ]
}
```

| Field | Is |
| --- | --- |
| `key` | The template's name in `managed_scripts.template`. Never rename a shipped one |
| `service` | Key of an entry in `resources/catalog/services.json`. The category, hosts, cookies, storage keys, Consent Mode signals, TCF vendor (`tcfVendor`) and load mode (`load`) come from there, and its description from the locale sources. `load: "tcf"` applies on TCF projects only; elsewhere the service waits for its category |
| `source` | The page of the vendor's own documentation the code was taken from |
| `note` | English text for the admin: what the template leaves to the site, or where the code comes from when the vendor shows it only in a dashboard |
| `parameters` | What the agency fills. `pattern` is a regular expression the value must match, `example` a value that does, `default` an optional prefill |
| `scripts` | The script elements in the order they are added, each with `src` or `inline`, and optional `attributes` (`id`, `crossorigin`, `data-*`). `{{key}}` is replaced by a parameter |

A parameter's pattern is all that keeps a value out of the code a visitor's browser runs. Anchor it at both ends and admit no quote, backslash, angle bracket, bracket or whitespace. `tests/Feature/ManagedScript/TemplatesManagedScriptTest.php` checks that for every shipped template, that the examples fit, that every parameter is used and that the rendered scripts validate against `$defs/ManagedScript`.

Where a vendor's loader only creates a script element for a fixed URL on a host other services share (Google's `www.googletagmanager.com`), the template states the URL as `src`, so the runtime marks the element with the right service instead of matching it by host.

## Adding a template

1. Take the install code from the vendor's own documentation and record the page in `source`. Never copy another consent tool's list.
2. Add the service to `resources/catalog/services.json` if it is missing, at `"version": "1.0.0"`, with first-party cookies checked against the Open Cookie Database, and its description to all 24 locale sources (`php artisan locales:check`). Then run `php artisan catalog:lock`.
3. Write the template file and run `php artisan test tests/Feature/ManagedScript`.

## Catalogue versions

Every entry in `resources/catalog/services.json` has a `version`, MAJOR.MINOR.PATCH, and `changes` names in one plain sentence what each version after 1.0.0 changed (`"1.1.0": "Adds *.zopim.com, where the legacy Zendesk Chat widget loads from."`). A project's service remembers the version it was copied from (`services.catalog_version`), so the admin can offer a newer one.

| Part | When | Applied by crumb |
| --- | --- | --- |
| MAJOR | What a visitor agrees to changes: the category or the purpose | Never; a person applies it in the Services section, which moves the service to the entry's category |
| MINOR | Adds hosts, cookies, storage keys or Consent Mode signals | In the draft, for services set to update automatically |
| PATCH | A correction that adds nothing: a retention, the privacy policy link, the name, the vendor | Yes, published too when nothing else waits, for services set to update automatically |

An update takes the entry's name, vendor, privacy policy link and TCF vendor, and adds the entry's hosts, cookies, storage keys and Consent Mode signals to the service's own, so what an agency added by hand stays; a cookie in both takes the entry's retention. Nothing is removed. A patch only corrects: a host or cookie removed by hand stays removed. `php artisan catalog:update` runs hourly and applies minor and patch versions to services set to "Update automatically" (the default; "Update by hand" is the other choice in the service dialog). A minor version changes the project's draft only: it reaches visitors with the next publish, approved by the client like any edit, and the publish review says "Google Analytics 4 updated to version 1.2.0". A patch publishes by itself, without approval and with the live version's runtime, when the draft is what is live and no request waits for the client ([0027](decisions/0027-catalogue-patches-publish-themselves.md)); the project's history says "Published by crumb" and "Google Analytics 4 updated to version 1.0.1". With other edits waiting it goes into the draft like a minor version. The service's history shows the system as the one who made it.

To change an entry: edit it, raise its version by the table above, add the line to `changes`, and run `php artisan catalog:lock`, which rewrites `resources/catalog/services.lock.json` (each entry's version and a hash of the rest). `tests/Feature/Service/CatalogVersionsTest.php` fails when an entry changed without a new version, when a version is not MAJOR.MINOR.PATCH or went down, and when the lock is stale; `catalog:lock` refuses the first two.

## Shipped templates

| Template | Key | Category | Parameters | Source |
| --- | --- | --- | --- | --- |
| Adobe Analytics | `adobe-analytics` | analytics | Embed code URL (`https://assets.adobedtm.com/launch-EN93497c30fdf0424eb678d5f4ffac66dc.min.js`) | <https://experienceleague.adobe.com/en/docs/platform-learn/implement-in-websites/configure-tags/add-embed-code> |
| Calendly | `calendly` | functional | none | <https://calendly.com/help/advanced-calendly-embed-for-developers> |
| Cloudflare Turnstile | `cloudflare-turnstile` | functional | none | <https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/> |
| Crisp | `crisp` | functional | Website ID (`0a1b2c3d-4e5f-6071-8293-a4b5c6d7e8f9`) | <https://help.crisp.chat/en/article/how-to-install-a-chat-software-on-nuxtjs-apps-1nko1cm/> |
| Criteo OneTag | `criteo` | marketing | Partner ID (`12345`) | <https://help.criteo.com/kb/guide/en/capture-online-store-intent-with-criteo-onetag-qRtjqWgKzF/Steps/775618> |
| Fathom Analytics | `fathom` | analytics | Site ID (`ABCDEFG`) | <https://usefathom.com/docs/script/embed> |
| Google Ads | `google-ads` | marketing | Google tag ID (`AW-123456789`) | <https://support.google.com/google-ads/answer/7548399> |
| Google AdSense (auto ads) | `google-adsense` | marketing, `load: "tcf"` | Publisher ID (`ca-pub-1234567890123456`) | <https://support.google.com/adsense/answer/9274516> |
| Google Analytics 4 | `google-analytics` | analytics | Measurement ID (`G-XXXXXXXXXX`) | <https://developers.google.com/tag-platform/security/guides/consent> |
| Google Publisher Tag (Ad Manager) | `google-publisher-tag` | marketing, `load: "tcf"` | Network code (`6355419`), ad unit path (`Travel/Europe/France/Paris`), width (`300`), height (`250`), div ID (`banner-ad`) | <https://developers.google.com/publisher-tag/guides/get-started> |
| Google Maps JavaScript API | `google-maps` | functional | API key (`AIzaSyXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX`) | <https://developers.google.com/maps/documentation/javascript/load-maps-js-api> |
| Google reCAPTCHA v3 | `google-recaptcha` | functional | Site key (`6LXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX`) | <https://developers.google.com/recaptcha/docs/v3> |
| Google Tag Manager | `google-tag-manager` | analytics | Container ID (`GTM-XXXXXXX`) | <https://support.google.com/tagmanager/answer/14847097> |
| Hotjar | `hotjar` | analytics | Site ID (`1234567`) | <https://github.com/hotjar/hotjar-js/blob/main/src/utils.ts> |
| HubSpot | `hubspot` | marketing | Hub ID (`12345678`) | <https://developers.hubspot.com/docs/api/events/tracking-code> |
| Intercom | `intercom` | functional | Workspace ID (`ecahpwf5`), API base (`https://api-iam.intercom.io`) | <https://developers.intercom.com/installing-intercom/web/installation> |
| LinkedIn Insight Tag | `linkedin-insight` | marketing | Partner ID (`1234567`) | <https://learn.microsoft.com/en-us/linkedin/marketing/conversions/deduplication> |
| Matomo | `matomo` | analytics | Matomo URL (`https://matomo.example.com/`), Site ID (`1`) | <https://developer.matomo.org/guides/tracking-javascript-guide> |
| Meta Pixel | `meta-pixel` | marketing | Pixel ID (`1234567890123456`) | <https://developers.facebook.com/docs/meta-pixel/get-started> |
| Microsoft Advertising UET | `microsoft-ads` | marketing | UET tag ID (`12345678`) | <https://github.com/MicrosoftDocs/Advertising/blob/main/advertising/msa-help/hlp_BA_CONC_UET_Setup_Master.md> |
| Microsoft Clarity | `microsoft-clarity` | analytics | Project ID (`abcdefghij`) | <https://clarity.microsoft.com/blog/microsoft-clarity-adds-support-for-custom-trusted-types-policies/> |
| Mouseflow | `mouseflow` | analytics | Website ID (`0a1b2c3d-4e5f-6071-8293-a4b5c6d7e8f9`) | <https://help.mouseflow.com/en/articles/4304790-install-mouseflow-on-your-prestashop> |
| Outbrain Pixel | `outbrain` | marketing | Marketer ID (`00a48561a62513714dfe43b5bc90dd2000`) | <https://www.outbrain.com/help/advertisers/create-conversions-using-the-outbrain-pixel/> |
| Pinterest Tag | `pinterest-tag` | marketing | Tag ID (`2612345678901`) | <https://help.pinterest.com/en/business/article/install-the-base-code> |
| Plausible Analytics | `plausible` | analytics | Script ID (`pa-XXXXX`) | <https://plausible.io/docs/proxy/guides/cloudflare> |
| Reddit Pixel | `reddit-pixel` | marketing | Pixel ID (`t2_abc123`) | <https://github.com/reddit/reddit-gtm-template/blob/master/template.tpl> |
| Snap Pixel | `snap-pixel` | marketing | Pixel ID (`6abc82ca-4a3a-4391-98ba-0317a8471234`) | <https://developers.snap.com/marketing-api/Ads-API/snap-pixel> |
| Taboola Pixel | `taboola` | marketing | Account ID (`1234567`) | <https://developers.taboola.com/pixel/docs/add-the-base-pixel-manually> |
| Tawk.to | `tawk` | functional | Property ID (`5f0a1b2c3d4e5f6071829304`), Widget ID (`default`) | <https://github.com/tawk/tawk-wordpress/blob/master/tawkto/templates/widget.php> |
| TikTok Pixel | `tiktok-pixel` | marketing | Pixel ID (`C4XXXXXXXXXXXXXXXXXX`) | <https://business-api.tiktok.com/portal/docs/pixel-cookie-consent-mode/v1.3> |
| Typeform | `typeform` | functional | none | <https://www.typeform.com/developers/embed/vanilla/> |
| Vimeo Player SDK | `vimeo` | functional | none | <https://github.com/vimeo/player.js> |
| X Pixel | `x-pixel` | marketing | Pixel ID (`o6ou1`) | <https://help.x.com/en/business-and-advertising/conversion-tracking-for-websites> |
| YouTube IFrame Player API | `youtube` | marketing | none | <https://developers.google.com/youtube/iframe_api_reference> |
| Zendesk Web Widget | `zendesk` | functional | Widget key (`18d3ed2d-b8d1-4abc-988f-8c109efc88bf`) | <https://developer.zendesk.com/documentation/zendesk-web-widget-sdks/sdks/web/messaging-web-widget-qs/> |

Three templates do not carry the vendor's dashboard snippet verbatim, because the vendor shows it only to signed-in customers: Hotjar (the code of Hotjar's own `@hotjar/browser` package), Tawk.to (the script of its own WordPress plugin) and Reddit (the calls its own Google Tag Manager template makes). Their notes say so. Google Tag Manager is the classic snippet split into its dataLayer push and its script URL.

## Google tags

Every Google service in the catalogue links Google's Business Data Responsibility page, <https://business.safety.google/privacy/>, as its privacy policy, because Google's EU User Consent Policy asks publishers and advertisers to link it ([help page](https://www.google.com/about/company/user-consent-policy-help/)). Their descriptions say that the data goes to Google and, for the ad and measurement services, that Google can use it for ads personalisation.

### What each tag reads

| Tag | Reads the TC string | Reads Consent Mode | Needs from crumb |
| --- | --- | --- | --- |
| Google Analytics 4, Google Ads (gtag.js) | No. The Google tag reads it only with `gtag_enable_tcf_support` or `enableAdvertiserConsentMode`, which crumb does not set | Yes: `analytics_storage`; `ad_storage`, `ad_user_data`, `ad_personalization`; `ads_data_redaction` | The denied default before the tag and an update after every choice. On TCF projects the TCF module sets the ad signals from Google's purpose mapping, with consent for Google (vendor 755) |
| Google Tag Manager | No | Yes, for tags with built-in consent checks | The default before the container. Or the [crumb Consent Mode template](../packages/gtm-template/README.md) when the container owns Consent Mode |
| Google AdSense, Google Publisher Tag | Yes, from `__tcfapi` without any setting | Not documented for publisher products; Google names only the TCF | A TCF project with Google (755) among the vendors and in the disclosed vendors segment; `__tcfapi` answering `addEventListener` at once; `load: "tcf"`, so the tag runs after a reject too. Personalised ads in the EEA, the UK and Switzerland need a Google-certified CMP ID |
| YouTube, Google Maps, reCAPTCHA | No | No | Category gating only |

AdSense and the Google Publisher Tag need no `gdpr`, `gdpr_consent`, `npa`, `requestNonPersonalizedAds` or `setPrivacySettings`: Google's tags forward the TC string themselves, and those parameters are for tagless requests or pages without a CMP ([Ad Manager](https://support.google.com/admanager/answer/9805023), [AdSense](https://support.google.com/adsense/answer/9804260)). If one were set, Google would apply the stricter of it and the TC string. Ad Manager waits for a valid TC string before it requests ads; AdSense serves no ad for an invalid one.

### Limited ads

With `load: "tcf"` an ad tag runs after any choice. After a reject, without consent for purpose 1, Google can still serve limited ads when the TC string establishes transparency for special purposes 1 and 2 and for Google as a vendor ([Ad Manager](https://support.google.com/admanager/answer/9882911), [AdSense](https://support.google.com/adsense/answer/14210870)). Both products have limited ads on by default. Google's AdSense TCF page also says that without consent for purpose 1 "you should not call Google's ad tag", while its own table on the same page says limited ads can serve then; crumb follows the table and the limited ads pages. A project that wants no ad call after a reject sets the service back to category gating. Before a choice the tag does not run, which Google lists as an option for a CMP ([AdSense](https://support.google.com/adsense/answer/7670312)).

### Basic and advanced Consent Mode

A project's `consentMode` ([consent model](contracts/consent-model.md#consent-mode)) changes only services that list Consent Mode signals. Advanced never sets `url_passthrough`, and crumb sets `ads_data_redaction` with the default ([0023](decisions/0023-tcf-certification-choices.md)).

| Template | Basic | Advanced |
| --- | --- | --- |
| Google Analytics 4 | Loads once its category is accepted, after the update | Loads at page start with `analytics_storage` denied and sends cookieless pings until the visitor allows analytics, also after a reject |
| Google Ads | Loads once its category is accepted, after the update | Loads at page start with the ad signals denied; with `ads_data_redaction` the tag redacts ad click identifiers while `ad_storage` is denied |
| Google Tag Manager | Loads once its category is accepted | The same: its service lists no signal, because the container holds tags of any vendor. For Google tags in the container to run before a choice, load the container on the site and use the crumb Consent Mode template with "Advanced Consent Mode" |
| Google AdSense, Google Publisher Tag | On TCF projects after any choice, elsewhere once the category is accepted | The same: they read the TC string, not Consent Mode |
| YouTube, Google Maps, reCAPTCHA | Once the category is accepted | The same |

The GA4 and Google Ads templates are the same code in both modes: crumb pushes the default before the tag runs, so `gtag('config')` sees denied signals until the update.
