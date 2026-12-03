# Google certification and IAB registration

For whoever operates a crumb install and wants Google to certify it as a consent management platform (CMP). Publishers who serve personalised ads with AdSense, Ad Manager or AdMob to visitors in the EEA, the UK or Switzerland need a certified CMP integrated with the TCF ([Google](https://support.google.com/admanager/answer/13554116)). Traffic from a CMP that is not certified may only be eligible for non-personalised or limited ads (same page).

**crumb is not certified, and a crumb install does not inherit a certificate.** Certification belongs to one entity and does not extend to its affiliates ([agreement](https://business.safety.google/consentmanagementrequirements/) 2(f)), and the intake form accepts IAB CMPs only. crumb is built to the requirements traced in [TCF](tcf.md#certification-readiness), so that any operator can apply ([0023](decisions/0023-tcf-certification-choices.md)). IAB's CMP Validator passes every automatic check on a staging-like install except the CMP registration, which needs your ID ([evidence](../evidence/tcf-certification.md)); neither IAB nor Google has assessed crumb.

The facts about IAB and Google on this page were read from [the sources](#sources) on 2026-11-29. Both change their fees, forms and criteria, so read the current pages before you act. This page is not legal advice. Read the [TCF Terms and Conditions](https://iabeurope.eu/wp-content/uploads/IABEurope_TransparencyConsentFramework_TermsConditions.pdf), the [TCF Policies](https://iabeurope.eu/iab-europe-transparency-consent-framework-policies/) and [Google's agreement](https://business.safety.google/consentmanagementrequirements/) yourself, with your lawyer, before you accept them.

## Who applies

The applicant is the legal entity that operates the CMP, which for crumb is whoever runs the install. One install has one CMP ID (`CRUMB_TCF_CMP_ID`), and every TC string it writes carries that ID.

| You | Your part |
| --- | --- |
| Run crumb for your own sites | Register as a **private CMP**: a publisher that runs its own CMP for its own purposes (TCF Policies, chapter I) |
| Run crumb for clients, as an agency or a hosting service | Register as a **commercial CMP**, one that offers CMP services to others. Your clients are publishers and register nothing |
| Use an install someone else operates | Nothing to register. TC strings carry that operator's CMP ID, and the status is theirs |

A commercial CMP must make sure its screens and signals comply. Where it lets a publisher customise something that may affect compliance, that publisher has to take on the CMP duties, register a private CMP and use its ID (TCF Policies, chapter II, 7(2)). crumb locks the layout, the main button contrast, custom CSS and IAB's standard texts on TCF projects, but a project can still override the banner's own texts, button labels included. Either forbid changes that affect compliance in your [terms](#4-terms-and-data-processing-agreement) and check them, or run a separate install with that publisher's own CMP ID.

Both types can apply to Google. The intake form asks which one you are.

## Apply

Do the steps in this order. Each depends on the one before, except that step 4 can be written at any time and must be in force before your first publisher goes live.

| Step | Needs | Result |
| --- | --- | --- |
| [1. Register with IAB Europe](#1-register-with-iab-europe) | A legal entity | An open CMP application |
| [2. Pass the CMP Validator](#2-pass-the-cmp-validator-on-a-staging-site) | A public staging site, desktop Chrome | A CSV IAB accepts, then a CMP ID |
| [3. Set the CMP ID](#3-set-the-cmp-id) | The ID on IAB's CMP list | TCF publishes in production |
| [4. Terms and data processing agreement](#4-terms-and-data-processing-agreement) | Your lawyer | Publisher duties and your right to suspend |
| [5. Publish your attestation](#5-publish-your-attestation) | The CMP ID, a privacy policy | The public statement IAB requires |
| [6. Apply to Google](#6-apply-to-google) | Steps 1 to 5, a live site, a test login | Google's review |

### 1. Register with IAB Europe

Complete the CMP application in IAB's CMP portal, linked as "Register as a CMP" on [Join the TCF](https://iabeurope.eu/join-the-tcf/). Registering means accepting the TCF Terms and Conditions and giving IAB the information it asks for, which you must keep up to date. IAB approves only once it can verify who controls the CMP and that you can maintain the service and follow the policies and specifications (TCF Policies, chapter II, 2).

- **Fee:** EUR 1,575 a year, without VAT or other taxes. It is not refunded, and IAB may change it for a renewal (Terms and Conditions, 4(e) and 6). IAB sends an invoice, payable by card or bank transfer.
- **When you pay:** the Terms say IAB asks for payment after you pass its verification (4(e) and 4(f)).
- **Term:** one year from the day IAB publishes your name on the CMP list, renewed by paying the next fee (4(g) and 9(a)).
- **Timing:** the pages read for this document name no processing time.

### 2. Pass the CMP Validator on a staging site

A new CMP gets its ID and its place on the CMP list only after passing validation, in which IAB checks the screens and the technical behaviour ([compliance programmes](https://iabeurope.eu/tcf-compliance-programmes/)). You test with IAB's [CMP Validator](https://chrome.google.com/webstore/detail/cmp-validator/ffhhjklgcfabkpholngojpkijlafjooc), a public extension for Chrome on Windows or macOS. A new CMP without live sites may use a staging site ([user guide](https://iabeurope.eu/wp-content/uploads/TCF-v2.2-CMP-Validator-User-Guide_15052023.pdf), May 2023; it was written for TCF 2.2).

**Set up a staging install.** Until IAB issues you one, you have no listed CMP ID, and a TCF publish refuses an ID that is not on IAB's list. The one exception is crumb's test ID 4095, accepted only while `APP_ENV` is `local` or `testing`. Use a separate install with its own database, with no real client data or consent records, and set:

```sh
APP_ENV=testing
APP_DEBUG=false
CRUMB_TCF_CMP_ID=4095
```

Use `testing` on a server the internet can reach. `local` opens the Horizon dashboard to anyone where Horizon runs, and with `APP_DEBUG=true` it also opens the development logins. 4095 is no registered CMP and must never reach production or real visitors. The pages read for this document don't say which ID a TC string should carry during validation, or whether the Validator accepts 4095. Ask IAB at `tcf.compliance@iabeurope.eu` before you test, and if it gives you an ID that is not on the CMP list yet, ask for a way to publish it: crumb has none for an unlisted ID other than 4095.

Then:

1. Check that the scheduler runs, and run `php artisan tcf:sync` once.
2. Create a project for a public staging page, [set up TCF](#publisher-documentation) the way a publisher would, with Google (755) among the vendors, and publish. If you will claim Additional Consent to Google, also select ad tech providers.
3. Open the staging page in Chrome as a first-time visitor. The guide asks for a standard window with cookies deleted for the main run, and an incognito window for checks that need a first visit; allow the extension in incognito.
4. Accept the default settings, run the Validator, and mark every manual check "Pass" or "Fail". `bun tests/e2e/tcf-validate.ts` in the crumb repository checks what a machine can decide of each first, with the check numbers the Validator uses. The info icon on each check says how to test it. The [controls catalogue](https://iabeurope.eu/wp-content/uploads/261104-Controls-Catalogue-TCF.pdf) describes what IAB audits.
5. Fix every failure and repeat. IAB issues no ID to a CMP that does not pass all requirements.
6. Choose "Save to CSV", then "Download CSV", and send the file to `tcf.compliance@iabeurope.eu`. The CSV holds the results for every site saved in that browser, so use a Chrome profile you use for nothing else.

If a check fails in crumb itself, not in your settings, open an issue in the crumb repository.

### 3. Set the CMP ID

Once IAB has issued the ID and lists it in the [CMP list](https://cmp-list.consensu.org/v2/cmp-list.json), set it on the production install and start the version table below.

```sh
CRUMB_TCF_CMP_ID=<your ID>
CRUMB_TCF_CMP_VERSION=1
```

crumb keeps its copy of the CMP list for as long as IAB's `Cache-Control` allows, a week if IAB sends nothing. If a publish still says the ID is not listed although the public list has it, fetch it again:

```sh
php artisan cache:forget tcf:cmp-list-fresh-until
php artisan tcf:sync
```

Then publish every TCF project. The variables are in [TCF](tcf.md#turning-it-on). A visitor holding a TC string with another CMP ID, such as the test ID, is asked again.

#### The CMP version

`CRUMB_TCF_CMP_VERSION` is the version number inside every TC string. crumb does not change it on its own. Keep a table next to your validator results that says which crumb release each number stands for, and which commit and runtime files that release had (`packages/runtime/dist/manifest.json`).

Raise it by one in the same deployment as any crumb release that changes the TCF screens, texts, signals or `__tcfapi`: in practice a change under `packages/runtime/src` or `locales/tcf`, or to how the app compiles TCF. A new runtime reaches a live project only through a publish, and the CMP version decides which runtime a publish crumb makes by itself carries:

- **A new Global Vendor List keeps each project's runtime** while `CRUMB_TCF_CMP_VERSION` is what the project was published with. Upgrading production therefore changes no banner until someone publishes or you raise the version. Validate the release on staging, and [tell Google](#before-a-material-change), before you raise it.
- **Once you raised the version**, the next list publishes every TCF project with the installed runtime and the new version (`cmp-version` in the history). To ship it at once, run `php artisan tcf:republish` ([TCF](tcf.md#the-global-vendor-list)), with `--dry-run` first. A person's publish always uses the installed runtime: a new CMP version alone offers a publish in the admin and needs no client approval, but a project with other unpublished edits publishes those too, and waits for approval where the client has that right.

### 4. Terms and data processing agreement

A CMP may work only with publishers who follow the TCF Policies (chapter II, 7(1)), and Google requires safeguards against publishers using a certified CMP in breach, on all traffic (agreement 3(a)(ii)). Put these duties into your terms and your data processing agreement. This is a checklist for your lawyer, not contract text. If you run crumb only for your own sites, you are the publisher and carry them yourself.

| The publisher must | Source |
| --- | --- |
| Follow the TCF Policies and Specifications, and Google's [EU user consent policy](https://www.google.com/about/company/user-consent-policy/) where it uses Google products | TCF Policies chapter IV, 17(1) and 18; Google |
| Keep every legally required disclosure in a public privacy policy, prominently linked from the content that uses the TCF | Chapter IV, 16(2) |
| Publish its [attestation](#the-publishers-attestation) naming your CMP ID | Chapter IV, 17(2) |
| Choose its vendors itself, keep the number justifiable, and know that a very large number raises legal risk for publisher and vendors. A commercial CMP should tell publishers this and may not impose a vendor list | Chapter II, 6(3); chapter IV, 20(1) |
| Leave IAB's purpose and feature names, definitions and translations unchanged, and write no banner title, text or button label that contradicts or weakens the TCF disclosures | Chapter IV, 21(5); agreement 3(a)(iii) |
| Keep a way to the settings on every page | Appendix B, C(f) |
| Keep the crumb tag first in `<head>`, not run a second TCF CMP, pass the signals on to its vendors, and update vendor tags when a vendor ships a compliance fix | Chapter IV, 20(7) and 20(8); the tag position and the single CMP are what crumb needs |
| Give you and IAB the information a compliance check asks for, without delay | Chapter IV, 22(1) |
| Fix a breach within the deadline you set, short enough to meet [IAB's 10 business days](#an-audit-finding) | Compliance programmes |

Reserve these rights for yourself:

- To switch TCF off for a publisher at once, without notice, when you reasonably believe it does not follow the policies or Google's certification criteria, when IAB says so, or when IAB suspends it, and to keep it off until you are satisfied the breach is fixed. Google requires exactly this (agreement 3(d)). IAB lets a CMP pause working with a publisher (chapter II, 7(3)).
- To refuse any instruction that breaks the policies (chapter II, 7(3); Terms and Conditions 5(a)(ii)).
- To report the publisher to IAB.
- To change the banner when IAB, Google or a regulator requires it.

Google's agreement also makes you solely liable to publishers for providing the certified CMP (3(a)(vi)). Hosted crumb's draft agreement in this repository (`resources/legal/dpa/`) has no TCF terms, so don't copy it expecting them.

### 5. Publish your attestation

Put a public statement in a prominent place, such as your privacy policy. It must affirm that you take part in the TCF, that you comply with its Policies and Specifications, and name your CMP ID (TCF Policies, chapter II, 3(2)). The policies give this example:

> *Organisation* participates in the IAB Europe Transparency & Consent Framework and complies with its Specifications and Policies. *Organisation* operates Consent Management Platform with the identification number *CMP ID*.

crumb does not add it to any page.

### 6. Apply to Google

Submit the [CMP certification intake form](https://support.google.com/admanager/contact/cmp_certification_interest) with "I am seeking a CMP Certification". Only IAB CMPs can take part. Google then contacts you with the next steps ([CMP requirements](https://support.google.com/admanager/answer/13554020)). For a web CMP, have this ready:

| The form asks for | With crumb |
| --- | --- |
| A primary contact and their email, and other contacts. Google encourages up to five so it can reach you and does not decertify you for silence | Use addresses more than one person reads |
| Legal company name, website, country | The entity that registered with IAB |
| IAB CMP ID | The ID from step 3, as on the CMP list |
| CMP type: commercial or private | [Who applies](#who-applies) |
| Whether you support Additional Consent, and which version | Yes, v2: crumb writes `2~…~dv.…` strings ([consent model](contracts/consent-model.md#tcf)). Google checks this only for CMPs that claim it, so claim it once a project with ad tech providers has passed your own test |
| Platform | Web. crumb has no app or CTV SDK |
| Documentation for implementing the consent banner | Public links to the [publisher documentation](#publisher-documentation) on your own site or repository, with your terms and how a publisher gets an account |
| A test login, "as a publisher would to create a consent banner" | See below |
| Your live sites where the CMP is deployed | Public pages with a published TCF project. Have at least one with a Google ad product |
| Acceptance of the [Consent Management Requirements Agreement](https://business.safety.google/consentmanagementrequirements/) | Read it first. You get 45 days from acceptance to bring publishers already on your CMP into line (3(b)) |

**The test login.** Make a team of its own on the production install with one sample client and project, and a user in it who can edit the project, set up TCF and publish. Give it no root rights and put no real client in that team, since the login leaves your organisation. Check the login yourself in a private window: TCF settings load, a publish works and the site shows the banner. Keep it working, because Google may re-audit.

Google says that certified CMPs appear in its public [list of certified CMPs](https://support.google.com/admanager/answer/13554116) after a successful review. The detailed criteria and the review's duration are not on the public pages. Do not call your CMP certified before Google does; the agreement forbids misrepresenting the program or your relationship with Google (clause 10).

## Keep it

| When | Do |
| --- | --- |
| Every year | Pay IAB's fee (EUR 1,575 plus taxes on 2026-11-29). Without renewal your participation ends |
| At least every 12 months | [Recertify with Google](#recertification) |
| Any time, at least every six months | Expect a re-audit. Google may re-audit every six months and after any change to its criteria (agreement 2(c)), and you must fix what it finds without undue delay or risk suspension |
| Before a material change | [Tell Google](#before-a-material-change) |
| Every crumb upgrade | Validate on staging, then set the [CMP version](#the-cmp-version) |
| Always | `tcf:sync` runs, so projects use the current or penultimate Global Vendor List ([TCF](tcf.md#the-global-vendor-list)). A project it names as not republished needs you |
| Always | Your contacts at IAB and Google are current. IAB sends warnings and Google its recertification reminder by email |
| IAB or Google announces a policy change | Read it, update crumb, validate, and check whether visitors must be asked again |
| IAB suspends your CMP | Tell Google immediately; it may suspend you in the program too (agreement 3(e)) |
| Your entity changes hands | Tell Google within seven calendar days of a change of control (agreement 11(b)) |
| You leave | IAB: `framework@iabeurope.eu`, effective within 30 days, no refund (Terms and Conditions 9(c)). Google: 30 days' written notice (agreement 5(a)). Then unset `CRUMB_TCF_CMP_ID` and publish every TCF project without TCF |

### Before a material change

The agreement requires you to notify Google **before** you make a material change available to publishers, including support for a kind of traffic you did not support before; Google may then re-audit (3(c)). Non-material updates that still meet the criteria need no notice. The agreement does not define "material". Treat these as material, and ask Google when unsure: changes to the first layer or the settings layer, to how consent is collected, stored or signalled, to Additional Consent or Consent Mode, and a new platform.

Do this before upgrading production, because the next [vendor list publication](#the-cmp-version) ships the new runtime by itself. The public pages name no channel for the notice. The intake form has the request type "I'd like to ask a question or update my status"; use it, or the contact Google gave you, and keep the reply.

## Runbooks

Keep a log for each case: when you learned of it, what you saw (URLs, screenshots, TC strings without visitors' identifiers), what you did and when, and every message sent and received.

### Suspend a publisher

Use this when you reasonably believe a publisher breaks the TCF Policies or Google's criteria, when a publisher instructs you to, when IAB tells you a publisher is not in compliance, or when IAB suspends or blocks it. IAB asks a CMP to notify it promptly and lets it pause the publisher (TCF Policies, chapter II, 7(3) and 7(4)). Google requires you to suspend (agreement 3(d)).

1. **Suspend.** Pick one project by its key, or every project of a team by the team's ID, which also covers projects created later:

   ```sh
   php artisan tcf:suspend --project=<key> --reason="…"
   php artisan tcf:suspend --team=<team id> --reason="…"
   ```

   Root can do the same in the admin on the TCF suspension screen, where your release ships it (`tcfSuspensions.create`, `lift` and `list`; the ability `tcf.suspend`, which no role grants). On a host without a shell this screen is the way.

   Each affected live publication is written again without TCF at once, as a system publication nobody approves, and a request waiting for approval that would bring TCF back is superseded. While suspended, a publish compiles no TCF. The project's other unpublished edits stay unpublished.

2. **Check the command's output.** It names the projects whose TCF went off. For each, open a live page after the pointer's cache time (`CRUMB_POINTER_MAX_AGE`, 300 seconds, plus any CDN in front that ignores it) in a private window, since a returning visitor's browser may run its old copy once more for up to a day, and run `typeof window.__tcfapi` in the browser console: it must say `"undefined"`. A site that embeds a versioned file `p_<key>.v<N>.js` instead of `p_<key>.js` never gets the change. Check the tag, and if it names a version, have the publisher change it to the pointer now.

   The banner stays, as a consent banner without TCF: services still wait for consent, services that ran under TCF with `load: "tcf"` wait for their category again, and no vendor gets a TC string from crumb.

3. **Tell the publisher** what you saw, what is off, since when, what it must fix and how it shows you.
4. **Notify IAB.** The TCF Policies say "promptly, according to MO procedures", where the MO is IAB Europe. IAB's public [non-compliance form](https://iabeurope.eu/tcf-non-compliance-submission-form/) takes reports about CMPs and vendors only, and no page read for this document names a channel for reports about publishers. Write to `tcf.compliance@iabeurope.eu`, the compliance address in the Validator guide, and ask IAB to confirm it is the right one. Include your CMP ID, the publisher's legal name and domains, what you observed and since when, what you did and when, and what has to happen before you lift. Send no consent records.
5. **Lift only when you are satisfied** the breach is fixed, and, where IAB suspended or blocked the publisher, once IAB has lifted it. Lift the same scope you suspended:

   ```sh
   php artisan tcf:suspend --project=<key> --lift
   php artisan tcf:suspend --team=<team id> --lift
   php artisan tcf:suspend                            # what is still suspended
   ```

   Lifting publishes nothing. The next publish of each project brings TCF back. Check the live page, and tell IAB and the publisher. Who suspended and lifted, why and when stay on record.

### An audit finding

IAB checks live installs and follows up complaints. What happens depends on the finding ([controls catalogue](https://iabeurope.eu/wp-content/uploads/261104-Controls-Catalogue-TCF.pdf), section 2, and [compliance programmes](https://iabeurope.eu/tcf-compliance-programmes/)):

| Finding | What IAB does |
| --- | --- |
| Tampering with TC strings | Suspends the CMP **at once**, for at least four weeks and until fixed, and says so publicly with the reasons. The fourth time in twelve months is permanent |
| Another material breach on the web | Sends a suspension warning by email with **10 business days** to fix it. Unfixed, the CMP is suspended until it is. The fourth such breach in twelve months suspends it at once for at least two weeks and until fixed |

The Validator guide of 2023 describes longer periods; use the catalogue of November 2026. Separately, the Terms and Conditions let IAB suspend or terminate for a material breach not fixed within 14 days of written notice, and without a cure period in the other cases of 9(d). If IAB suspends your CMP for any reason, tell Google immediately.

For a warning, plan to be done well before day 10:

| By | Do |
| --- | --- |
| Day 1 | Record when the email arrived and the date 10 business days later. If the warning doesn't make clear how IAB counts, ask, and plan for the earlier date. Name one owner. Acknowledge receipt |
| Day 2 | Reproduce the finding on the named site and note the CMP version, crumb release and Global Vendor List version. Decide the cause: one publisher's settings or site, your install's setup, or crumb's code |
| Day 2 | If a publisher causes it and will not fix it in time, [suspend the publisher](#suspend-a-publisher). If any signal can be positive without the visitor's action, treat it as tampering: suspend TCF for every affected project now |
| Day 5 | Fix. Settings: correct and publish. Setup: check the scheduler, `tcf:sync` and the CMP ID. Code: report it to crumb or fix your fork, and run `bun run check` in `packages/runtime` and `bin/gate` |
| Day 7 | Run the Validator on staging and fix what fails. [Tell Google](#before-a-material-change) if the fix is a material change |
| Day 8 | Deploy, [raise the CMP version](#the-cmp-version) if the banner or signals changed, and publish **every** affected project now. Don't wait for the next vendor list publication |
| Day 9 | Verify on the live sites, then answer IAB with the cause, the fix, the date it went live and the evidence |

Check whether the same fault is on other projects, not only the one IAB named. For a finding from Google's re-audit there is no fixed period: follow Google's instructions without undue delay (agreement 2(c)).

### Recertification

Google requires recertification at least every twelve months and sends an email reminder before the deadline. It may ask earlier when its criteria change ([CMP requirements](https://support.google.com/admanager/answer/13554020)). Missing the agreement's criteria revokes the certification (2(e)).

1. When you are certified, put the date eleven months later in a calendar more than one person sees. Don't rely on the reminder alone.
2. A month before: check that the IAB membership is paid and your CMP is on the CMP list, run the Validator against a live install, check that the contacts, the documentation links, the test login and the live sites you gave Google still work, and read Google's current requirements and the current controls catalogue for new checks.
3. Follow the instructions in Google's email. The intake form also has the request type "I'd like to kick off Recertification".
4. Record the new date and what you sent.

## Publisher documentation

How a publisher gets a TCF banner in crumb, and what crumb decides for them. Operators can link this section in Google's form. The wire formats are in the [consent model](contracts/consent-model.md#tcf).

### Before you start

The operator must have turned TCF on with an IAB CMP ID. Until then the TCF settings only say that it is off, and nothing of TCF is published. TCF alone does not make Google serve personalised ads in the EEA, the UK or Switzerland; the CMP ID must also be certified by Google.

### Set up a project

Each setting is saved with the project and takes effect with the next publish. Where your release's admin has no control for a setting yet, it can only be set through the named mutation.

1. **Turn on TCF** in the project's TCF settings, and set the **publisher's country** (`tcfSettings.update`).
2. **Choose vendors** from the Global Vendor List. crumb preselects none. It suggests Google (755) and the vendors your services belong to, never offers "all", and warns above 100. Choose only those you work with. For Google ad products, Google must be among them. If you use mediation, include every mediation partner, or Google leaves it out of the waterfall ([Google](https://support.google.com/admanager/answer/9805023)).
3. **Link each service to its vendor**.
4. **Publisher restrictions** (`requireConsentPurposes`), optional: for purposes 2, 7, 9 and 10, every selected vendor that registered the purpose as flexible must ask for consent and may not rely on legitimate interest. Google registers these four as flexible with legitimate interest as the default (same page).
5. **Ask again after an accept** (`reaskAfterAcceptDays` in the policy), optional: 183 to 396 days, 365 by default. A stored TC string older than 396 days never counts.
6. **Theme:** fix what the publish review names.
7. **Publish.** The review lists everything that blocks it. Put the project's snippet first in `<head>`, using the `p_<key>.js` address.
8. **Complete your site:** the [attestation](#the-publishers-attestation), your privacy policy, and a way back to the settings.

Afterwards, [scan](scanning.md) the site. A new Global Vendor List republishes TCF projects by itself. Adding a vendor or an ad tech provider, changing restrictions or a new TCF policy version asks visitors again.

### Settings crumb forces

| On a TCF project | Why |
| --- | --- |
| Opt-in in every region, whatever the policy settings say, with no region lookup | The TCF allows a positive consent signal only after a clear affirmative action (TCF Policies, chapter II, 5(3)), and crumb never applies opt-out behaviour to TCF traffic ([0023](decisions/0023-tcf-certification-choices.md)) |
| The modal layout, which covers the page until the visitor chooses | The consent screen must be prominent and cover all or substantially all of the content (Appendix B, C(a); controls catalogue policy check 1). Another layout blocks the publish, and the runtime uses the modal in any case |
| The settings button on every page after a choice. A publish also needs the button turned on in the theme, or your confirmation that every page links to the settings (`resurfaceLink`) | Visitors must be able to open the screen again from every page and withdraw as easily as they accepted (Appendix B, C(f); policy checks 31 and 32). The button shows in the theme's corner, or bottom left, even with only the confirmation. Pages with the embedded cookie information have its button instead |
| At least 5:1 contrast for the two main buttons, in light and dark. Other projects need 4.5:1 | Appendix B, C(g); policy check 11. A weaker theme blocks the publish |
| No custom CSS | It could hide or restyle what visitors must see, and Google requires every customisation to meet its criteria (agreement 3(a)(iii)). Any custom CSS blocks the publish |
| Consent comes only from a click in the banner: `crumb.acceptAll()` and `crumb.accept()` open it, `crumb.rejectAll()` works | The same affirmative action rule. A visitor whose TC string is lost or invalid is asked again |
| IAB's standard purpose and feature texts as published | Publishers must not change them (chapter IV, 21(5)) |

With consent shared across subdomains, a publish also needs the [page about the group](#shared-consent-across-subdomains). The banner's own title, texts and button labels stay editable per project. Don't write anything there that contradicts or weakens the TCF disclosures, or that makes one main choice read as less than the other. TCF projects may offer all 27 locales. Their TCF labels are drafts nobody has reviewed ([0023](decisions/0023-tcf-certification-choices.md)), so check the locales you publish.

### Additional Consent

For Google's ad tech partners that are not on the Global Vendor List, crumb supports Google's [Additional Consent](https://support.google.com/admanager/answer/9681920), version 2. Select them in the project's ad tech providers (`atps`); the list comes from Google's provider file, without those the Global Vendor List already covers. None is selected by default.

With providers selected, the banner counts them on the first layer and lists them in their own section, apart from the TCF vendors, each with its privacy link and its own switch. crumb writes the AC string beside the TC string, only together with it, returns it as `addtlConsent` from `__tcfapi`, and stores it in the consent record. An AC string with hundreds of providers can exceed a cookie's 4,096 bytes; with [shared consent](#shared-consent-across-subdomains) the visitor is then asked on every page, so keep the list short.

### Limited ads

A service can run **governed by TCF** (`load: "tcf"`) instead of waiting for its category. It then loads after any choice, a reject included, and reads the visitor's TCF choices itself; before a choice it does not load. This lets Google serve [limited ads](https://support.google.com/admanager/answer/9882911), without personal data for personalisation, when consent is refused but the TC string establishes transparency for special purposes 1 and 2 and for Google as a vendor. The catalogue's AdSense and Google Publisher Tag entries use it on TCF projects. The service needs its TCF vendor, or the publish is blocked.

If you want no ad request after a reject, set the service back to waiting for its category. Google has programmatic limited ads on by default, and they use cookies and local storage to detect invalid traffic. Google leaves it to the publisher to decide whether to keep that, so decide it with your lawyer and turn it off in the Google product if not. [Managed scripts](managed-scripts.md#google-tags) lists what each Google tag reads.

### Consent Mode, basic and advanced

crumb sends Google Consent Mode v2 on every project. On a TCF project the ad signals follow Google's mapping of the TCF choices and need consent for Google (755).

**Basic** is the default: no Google tag with a Consent Mode signal loads before it is allowed. **Advanced** (`consentMode: "advanced"` in the policy settings), off unless you turn it on, loads every service that lists a Consent Mode signal from the start of the page, with the signals denied until the visitor allows them. So before any choice, and after a reject, Google tags still send requests to Google: [cookieless pings](https://developers.google.com/tag-platform/security/concepts/cmp). crumb sets `ads_data_redaction`, which redacts ad click identifiers while `ad_storage` is denied, and never sets `url_passthrough`. Describe this in your privacy policy and decide with your lawyer whether it is lawful for you. A publish is refused when a service that is not one of the catalogue's Google tags lists signals. The [scanner](scanning.md) reports what these tags contact before consent as violations.

### Shared consent across subdomains

A project can share one choice across the subdomains of one domain (`cookieDomain` in the project settings), for example `www.`, `shop.` and `blog.example.com`. On a TCF project this is TCF's group-specific scope: crumb keeps the TC string in a cookie for the whole domain, every subdomain reads and changes it, and the banner says that the choice applies to the domain and all its subdomains.

You must provide a **page about the group of sites** and enter its address (`groupUrl`); without it the publish is blocked. The banner links it with that notice (TCF Policies, Appendix B, C(b)(VII) and D(c)(II)). Name the sites in the group and who controls them. IAB allows group scope only for properties of, or controlled by, the same organisation, with the notice and link on the first layer and with each property letting visitors manage their choices ([TCF FAQ](https://iabeurope.eu/tcf-faqs/)). So put the crumb tag and a way to the settings on every subdomain that shares the cookie. Different domains, such as `example.com` and `example.de`, always ask separately.

### The publisher's attestation

Publishers must state in a prominent place, such as the privacy policy, that they take part in the TCF, comply with its Specifications and Policies, and use the CMP with this ID (TCF Policies, chapter IV, 17(2)):

> *Organisation* participates in the IAB Europe Transparency & Consent Framework and complies with its Specifications and Policies. *Organisation* uses the Consent Management Platform with the identification number *CMP ID*.

A publisher with a private CMP writes "operates" instead of "uses". The CMP ID is shown in the project's TCF settings. crumb's cookie information embed does not include this statement, so add it to the page text.

Publishers using Google products have further duties under Google's [EU user consent policy](https://www.google.com/about/company/user-consent-policy/): get legally valid consent for cookies and for personalised ads, keep records, say clearly how to withdraw, and identify each party that receives data, with easy access to information on how it uses it. The policy's [help page](https://www.google.com/about/company/user-consent-policy-help/) asks for a link to Google's [Business Data Responsibility page](https://business.safety.google/privacy/). crumb's catalogue links it for Google services, and [consent records](consent-records.md) cover the records.

## Sources

All read on 2026-11-29.

| Source | Used for |
| --- | --- |
| [IAB Europe: Join the TCF](https://iabeurope.eu/join-the-tcf/) | Registration, fee, ID after validation |
| [TCF Terms and Conditions](https://iabeurope.eu/wp-content/uploads/IABEurope_TransparencyConsentFramework_TermsConditions.pdf), April 2023 | Fee, taxes, payment, term, suspension, termination |
| [TCF Policies](https://iabeurope.eu/iab-europe-transparency-consent-framework-policies/), version 2026-05-29.5.0.b | CMP and publisher duties, attestation, screens |
| [TCF Controls Catalogue](https://iabeurope.eu/wp-content/uploads/261104-Controls-Catalogue-TCF.pdf), November 2026 | Audit checks and enforcement |
| [TCF compliance programmes](https://iabeurope.eu/tcf-compliance-programmes/) | Validation before the ID, enforcement |
| [CMP Validator user guide](https://iabeurope.eu/wp-content/uploads/TCF-v2.2-CMP-Validator-User-Guide_15052023.pdf), 15 May 2023 | Running the Validator, the CSV |
| [TCF non-compliance form](https://iabeurope.eu/tcf-non-compliance-submission-form/) | What it accepts |
| [TCF FAQ](https://iabeurope.eu/tcf-faqs/) | Group scope |
| [Google: requirements for publishers](https://support.google.com/admanager/answer/13554116) | Who needs a certified CMP, certified list |
| [Google: requirements for CMPs](https://support.google.com/admanager/answer/13554020) | Certification, Additional Consent checks, recertification |
| [Google: CMP certification intake form](https://support.google.com/admanager/contact/cmp_certification_interest) | What the application asks for |
| [Google Consent Management Requirements Agreement](https://business.safety.google/consentmanagementrequirements/) | Entity, re-audits, suspension, changes, termination |
| [Google: TCF publisher integration](https://support.google.com/admanager/answer/9805023) | Restrictions, mediation |
| [Google: Additional Consent](https://support.google.com/admanager/answer/9681920) | The AC string |
| [Google: limited ads](https://support.google.com/admanager/answer/9882911) | Limited ads |
| [Google: EU user consent policy](https://www.google.com/about/company/user-consent-policy/) and its [help page](https://www.google.com/about/company/user-consent-policy-help/) | Publisher duties |
| [Google: Consent Mode for CMP providers](https://developers.google.com/tag-platform/security/concepts/cmp) | Cookieless pings |
