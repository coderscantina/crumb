# Managed scripts

A managed script is a tag crumb hosts for a project. The agency picks a template for a common service and fills its parameters, such as the GA4 measurement ID; crumb loads the tag on the site once the visitor accepts the category of its service. The site carries nothing but the crumb snippet. The wire format is `scripts` in the [published config](contracts/consent-model.md#managed-scripts); the choices behind it are in [0020](decisions/0020-managed-scripts-and-cookie-information.md).

## How it runs

- In the admin, a managed script is added from the catalogue dialog that the Services and the Scripts section of a project share: pick the service, leave "Let crumb load the tag" on and fill the ID, which is checked against the template's pattern while it is typed. Adding one adds the template's catalogue service to the project when it is not there yet, with its hosts, cookies and Consent Mode signals, in the catalogue's category or the one picked in the dialog. The Services section shows for every service whether crumb loads its tag or the site marks it with `data-crumb`; the Scripts section lists the managed tags alone. The service is edited like any other, so the agency can move it to another category.
- Publishing renders every managed script from its template and parameters into the config. A script whose template is gone, or whose stored parameters no longer fit it, is left out.
- The runtime adds a script to the page when its service is allowed and never before ([runtime](../packages/runtime/README.md#behaviour)). Google tags run in basic Consent Mode: crumb pushes the denied default when the page starts and the update before it adds the tag.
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
| `service` | Key of an entry in `resources/catalog/services.json`. The category, hosts, cookies, storage keys and Consent Mode signals come from there, and its description from the locale sources |
| `source` | The page of the vendor's own documentation the code was taken from |
| `note` | English text for the admin: what the template leaves to the site, or where the code comes from when the vendor shows it only in a dashboard |
| `parameters` | What the agency fills. `pattern` is a regular expression the value must match, `example` a value that does, `default` an optional prefill |
| `scripts` | The script elements in the order they are added, each with `src` or `inline`, and optional `attributes` (`id`, `crossorigin`, `data-*`). `{{key}}` is replaced by a parameter |

A parameter's pattern is all that keeps a value out of the code a visitor's browser runs. Anchor it at both ends and admit no quote, backslash, angle bracket, bracket or whitespace. `tests/Feature/ManagedScript/TemplatesManagedScriptTest.php` checks that for every shipped template, that the examples fit, that every parameter is used and that the rendered scripts validate against `$defs/ManagedScript`.

Where a vendor's loader only creates a script element for a fixed URL on a host other services share (Google's `www.googletagmanager.com`), the template states the URL as `src`, so the runtime marks the element with the right service instead of matching it by host.

## Adding a template

1. Take the install code from the vendor's own documentation and record the page in `source`. Never copy another consent tool's list.
2. Add the service to `resources/catalog/services.json` if it is missing, with first-party cookies checked against the Open Cookie Database, and its description to all 24 locale sources (`php artisan locales:check`).
3. Write the template file and run `php artisan test tests/Feature/ManagedScript`.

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
| Google Analytics 4 | `google-analytics` | analytics | Measurement ID (`G-XXXXXXXXXX`) | <https://developers.google.com/tag-platform/security/guides/consent> |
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
