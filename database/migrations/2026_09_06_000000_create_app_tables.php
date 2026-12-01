<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the app adds on top of the framework's own tables. One file
 * rather than one per surface: none of it has shipped to a database that is
 * not disposable, so there is nothing for an incremental migration to
 * protect, and a reader gets the whole schema in one read.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per browser holding a session. The primary key is the
        // SHA-256 of the session id, never the id itself: a dump of this table
        // cannot be replayed as a cookie. Revocation is a flag the owning
        // browser trips on its next request, which is how the framework's own
        // AuthenticateSession invalidation already behaves.
        Schema::create('user_sessions', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_active_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'last_active_at']);
        });

        // A requested address change, pending until the link mailed to the new
        // address is opened. Only the token hash is stored, as with invites.
        Schema::create('email_changes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('new_email');
            $table->char('token_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Append-only trail of the things a user would want to notice: sign
        // ins, credential changes, session revocations.
        Schema::create('security_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event', 64);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'id']);
        });

        // A named list state: the search term, the filter chips, the sort and
        // the page size of one table, kept so the user can come back to it.
        // `scope` is the table's own key ("people"), so two lists never see
        // each other's views. Per team: a list in one team is not the list
        // of the same name in another.
        Schema::create('saved_views', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scope', 64);
            $table->string('name', 80);
            $table->json('params');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['team_id', 'user_id', 'scope', 'name']);
            $table->index(['team_id', 'user_id', 'scope']);
        });

        // The inbox. Laravel's own notifications table with the escalation
        // plan added: `channels` is the ladder the notification was sent
        // with, `deliveries` is a channel-to-timestamp map of what actually
        // went out, and `archived_at` is the third state on top of the
        // framework's read/unread. `read_at` is what the app calls "seen",
        // and is the signal that stops the ladder.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->ulidMorphs('notifiable');
            $table->json('data');
            $table->json('channels');
            $table->json('deliveries');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // The inbox query in one index: this person's rows, unarchived
            // first, newest first.
            $table->index(['notifiable_type', 'notifiable_id', 'archived_at', 'created_at'], 'notifications_inbox_idx');
        });

        // One row per (user, notification type). A missing row is "has not
        // chosen" and takes the type's declared defaults; an empty channel
        // list is a deliberate "inbox only". The two must stay distinct,
        // which is why the preferences endpoint writes a row per type rather
        // than only for the ones switched on.
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 96);
            $table->json('channels');
            $table->timestamps();

            $table->unique(['user_id', 'type']);
        });

        // A number waiting on the code texted to it. Same shape as
        // email_changes: one pending row per user, only the code's hash
        // stored, an expiry, and an attempt counter, because six digits are
        // guessable and a phone number is a second factor for some people.
        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('phone', 24);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Sanctum's table, written out because its stub uses integer morphs and
        // every model here has a ULID. A token opens the MCP
        // endpoint and nothing else; only the SHA-256 of the token is stored.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->ulidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        // A passkey: the public key of a WebAuthn credential and what the
        // last ceremony left on it (sign count, backup flags), as the
        // webauthn library serializes it. `credential_id` is the base64url
        // id the browser sends, unique across accounts so one credential can
        // never sign in to two of them.
        Schema::create('passkeys', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->index()->constrained('users')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // What changed on an Auditable row, by whom, written in the same
        // transaction as the change so a rolled-back write leaves no entry.
        // `changes` maps a field to its before and after; a hidden or
        // encrypted field is listed as redacted, never with its values.
        //
        // `team_id` is the subject's team. An entry about something no team
        // owns (a person's own account) carries the team it was made in, or
        // none from a console command, and is then in nobody's history.
        Schema::create('audit_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->ulidMorphs('subject');
            $table->string('event', 16);
            // Not foreign keys: the trail outlives the people in it, and the
            // entry for someone deleting their own account names an actor
            // whose row is already gone. A missing actor reads as the system.
            $table->ulid('actor_id')->nullable()->index();
            $table->json('changes');
            $table->timestamp('created_at')->index();

            // The history query: one record's entries, newest first.
            $table->index(['subject_type', 'subject_id', 'id']);
        });

        // A file on a record. The path is ours (a ULID and an extension read
        // from the bytes), never the client's filename, which is kept in
        // `name` for display and the download header only.
        Schema::create('attachments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->ulidMorphs('attachable');
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 32);
            $table->string('path');
            $table->string('name');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->timestamps();
        });

        // Where record changes are posted. `events` holds patterns such as
        // `posts.updated`, `posts.*` or `*`. The secret signs every delivery
        // and is stored encrypted, because it has to be read back to sign.
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('description')->nullable();
            $table->text('secret');
            $table->json('events');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // One event on its way to one endpoint. The row id is the
        // `webhook-id` header, stable across retries, so a receiver can drop
        // a duplicate.
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->string('event', 96);
            $table->json('payload');
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['webhook_endpoint_id', 'id']);
            $table->index('created_at');
        });

        // An agency's customer. Its people see only its projects, and
        // `rights` is what they may do there: `read-only`, `approve` (every
        // publish waits for one of them to approve it) or `edit` (they change
        // and publish their projects themselves). Decision 0003.
        Schema::create('clients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('name', 128);
            $table->string('rights', 16)->default('read-only');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['team_id', 'name']);
        });

        // One site, or a group of domains sharing one banner. `key` is the
        // public project key in every published file name (p_<key>.js), so it
        // is unique across teams and never changes. `version` is the edit
        // lock forms hold; what was published lives in `publications`, so a
        // publish never moves it. Texts, theme and policy are edited as
        // wholes, so they are columns rather than rows: `texts` maps a locale
        // to its overrides of the shipped sources, `policy_regions` a region
        // to its mode. A test environment (0026) is a row of its own with
        // `parent_id` naming production and `environment` its name; both
        // are null on production. `promoted_at` is when a test environment
        // last went to production.
        Schema::create('projects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignUlid('parent_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->string('environment', 32)->nullable();
            $table->timestamp('promoted_at')->nullable();
            $table->string('key', 32)->unique();
            $table->string('name', 128);
            $table->json('domains');
            $table->string('default_locale', 2);
            $table->json('locales');
            $table->string('privacy_policy_url', 2048)->nullable();
            $table->string('imprint_url', 2048)->nullable();
            // The registrable domain whose subdomains share one consent (0021),
            // and on TCF projects the page about that group of sites (0023).
            $table->string('cookie_domain', 253)->nullable();
            $table->string('group_url', 2048)->nullable();
            $table->string('policy_default', 8)->default('opt-in');
            $table->json('policy_regions');
            $table->unsignedSmallInteger('reask_after_reject_days')->default(182);
            // Null: the consent model's 365 days (0023).
            $table->unsignedSmallInteger('reask_after_accept_days')->nullable();
            // Google Consent Mode: basic or advanced (GoogleConsentMode, 0023).
            $table->string('consent_mode', 8)->default('basic');
            $table->json('theme');
            $table->json('texts');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['team_id', 'client_id']);
            $table->unique(['parent_id', 'environment']);
        });

        // A purpose group visitors accept or reject. Every project has
        // necessary, functional, analytics and marketing; custom ones carry
        // their own name and description for locales without an override.
        Schema::create('categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('key', 32);
            $table->string('name', 128)->nullable();
            $table->text('description')->nullable();
            $table->boolean('preselected')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        // One vendor integration on a project's sites. `catalog_key` names
        // the catalogue entry it was added from, whose shipped descriptions
        // it uses in every locale without an override. Hosts, cookies,
        // storage and Consent Mode signals are the config's own shapes.
        // `tcf_vendor` is the GVL vendor the service belongs to on TCF
        // projects (milestone 07).
        Schema::create('services', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('key', 32);
            $table->string('catalog_key', 32)->nullable();
            // The catalogue entry's version it was copied from or last updated to,
            // and whether crumb applies newer minor and patch versions (CatalogUpdates).
            $table->string('catalog_version', 16)->nullable();
            $table->string('catalog_updates', 8)->default('auto');
            $table->string('name', 128);
            $table->string('vendor', 128);
            $table->text('description');
            $table->string('privacy_policy_url', 2048);
            $table->json('hosts');
            $table->json('cookies');
            $table->json('storage');
            $table->json('consent_mode');
            $table->unsignedInteger('tcf_vendor')->nullable();
            // When it runs (ServiceLoad): `tcf` only takes effect with a TCF vendor.
            $table->string('load', 8)->default('category');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        // A tag crumb hosts for a project: a script template from
        // resources/catalog/scripts and the project's parameters for it.
        // It runs with its service, so it goes when the service goes.
        Schema::create('managed_scripts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('template', 64);
            $table->json('parameters');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // Every publish of a project, and every publish waiting for a
        // client's approval. `config` and `locales` are the compiled files
        // without the version stamps, which are set when the files are
        // written; `scope` is what scope_version is compared against. A
        // published row is the record of what visitors of that config
        // version were asked, which consent records point at by version.
        // `system` says why crumb published by itself (SystemPublication),
        // null for a publish a person asked for.
        Schema::create('publications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('status', 16);
            $table->unsignedInteger('config_version')->nullable();
            $table->unsignedInteger('scope_version')->nullable();
            $table->json('config');
            $table->json('locales');
            $table->json('scope');
            $table->foreignUlid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('system', 16)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            // What the client's person wrote when they declined.
            $table->string('decline_reason', 1000)->nullable();
            // Service key => catalogue version of its services from the catalogue,
            // so the publish review can say a service was updated to a version.
            $table->json('catalog')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            // The banner experiment this publish ran, if any. No foreign key:
            // experiments are created further down, and both go with the project.
            $table->ulid('experiment_id')->nullable();

            $table->index(['project_id', 'status']);
        });

        // The last install check of a project: per domain, whether its home
        // page loads the project's pointer file.
        Schema::create('install_checks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            $table->json('results');
            $table->timestamp('checked_at');
            $table->timestamps();
        });

        // The reactive registry for REACTIVE_REGISTRY=database, the shared-host
        // mode's stand-in for Redis. Created in every mode, so switching is a
        // config change. Expiries are unix seconds; lock expiries milliseconds.
        Schema::create('reactive_computations', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->longText('payload');
            $table->unsignedBigInteger('expires_at')->index();
        });

        Schema::create('reactive_subscriptions', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('computation_key', 64)->index();
            $table->string('user_id', 64)->index();
            $table->text('payload');
            $table->unsignedBigInteger('expires_at')->index();
        });

        // dep_column '' is a table-level dependency.
        Schema::create('reactive_deps', function (Blueprint $table) {
            $table->string('dep_table', 64);
            $table->string('dep_column', 64);
            $table->string('dep_value', 191);
            $table->string('computation_key', 64)->index();

            $table->primary(['dep_table', 'dep_column', 'dep_value', 'computation_key']);
        });

        Schema::create('reactive_locks', function (Blueprint $table) {
            $table->string('key', 96)->primary();
            $table->string('owner', 64);
            $table->unsignedBigInteger('expires_at');
        });

        Schema::create('reactive_mutation_ids', function (Blueprint $table) {
            $table->id();
        });

        // ---- Milestone 05: consent records --------------------------------
        //
        // One row per visitor choice, written by the consent endpoint and
        // never changed afterwards. No raw IP and no user agent: `ip` is the
        // visitor's network (IPv4 /24, IPv6 /48) and `browser` the family.
        // `config_version` names the publication the visitor answered, so
        // (project_id, config_version) joins `publications` for what they
        // were asked. `consent_id` comes from the browser and repeats on
        // every later choice of the same visitor. `consent:purge` deletes
        // rows past their team's retention. No foreign keys: a record is
        // proof and outlives its project and team (decision 0016).
        Schema::create('consent_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('team_id');
            $table->ulid('project_id');
            $table->uuid('consent_id');
            $table->unsignedInteger('config_version');
            $table->json('choices');
            $table->string('mode', 8);
            $table->string('region', 8)->nullable();
            $table->boolean('gpc');
            $table->text('tc_string')->nullable();
            // Google's Additional Consent string beside the TC string (0023).
            $table->text('ac_string')->nullable();
            $table->string('ip', 39)->nullable();
            $table->string('browser', 24);
            $table->timestamp('created_at');
            // The experiment variant, `a` or `b`, on a visitor's first answer
            // while the publication ran an experiment (decision 0024).
            $table->char('variant', 1)->nullable();
            // From a test environment (0026): kept 30 days, left out of
            // exports and statistics.
            $table->boolean('test')->default(false);

            $table->index('consent_id');
            $table->index(['project_id', 'created_at']);
            $table->index(['team_id', 'created_at']);
            // A banner experiment's results read the answers with a variant
            // of the versions that ran it.
            $table->index(['project_id', 'config_version', 'variant']);
            // `consent:rollup` reads the records of a time window across
            // every team.
            $table->index('created_at');
            // `consent:purge` drops test records after 30 days.
            $table->index(['test', 'created_at']);
        });

        // A team's consent settings. No row means the defaults: records are
        // kept 36 months (config crumb.consent.retention_months). No foreign
        // key: the row stays after its team is deleted, so the purge still
        // knows the retention of the records left behind.
        Schema::create('consent_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('team_id')->unique();
            $table->unsignedSmallInteger('retention_months');
            $table->timestamps();
        });

        // What the dashboard and a project's statistics read: the records of
        // a project and UTC day, counted once per dimension, so a year of
        // statistics never touches `consent_records`. `dimension` is `total`,
        // `mode`, `region`, `browser` or `category`, and `segment` the value
        // counted (`opt-in`, `DE`, `Firefox`, `analytics`; empty for the
        // total and for a record without a region). `accepted` and
        // `rejected` count the records that accepted or rejected everything
        // they were asked; in the `category` dimension they count that one
        // category. Counts only, nothing a record does not hold.
        // `consent:rollup` adds every record exactly once and `consent:purge`
        // drops the days past retention. A cache of existing projects: the
        // rows go with their project, the records stay (decision 0019).
        Schema::create('consent_daily_stats', function (Blueprint $table) {
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('dimension', 8);
            $table->date('day');
            $table->string('segment', 32);
            $table->unsignedInteger('records');
            $table->unsignedInteger('accepted');
            $table->unsignedInteger('rejected');
            $table->unsignedInteger('gpc');

            // Clustered on MySQL and MariaDB: one project's days of one
            // dimension sit next to each other.
            $table->primary(['project_id', 'dimension', 'day', 'segment']);
            $table->index(['team_id', 'day']);
        });

        // How far `consent:rollup` has counted: every record received before
        // `counted_until` is in `consent_daily_stats`, none after it. One
        // row, moved in the transaction that adds the counts.
        Schema::create('consent_rollup_cursor', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('counted_until')->nullable();
        });
        // ---- end of milestone 05 -------------------------------------------

        // Milestone 07, IAB TCF 2.3 (decision 0007). ---------------------------

        // The Global Vendor List as `tcf:sync` last fetched it, for the whole
        // installation, so no team. `document` is vendor-list.json as IAB
        // publishes it, `translations` maps a language to its
        // purposes-<lang>.json. A sync keeps the newest version only: what a
        // publish compiled from it is kept in `publications`.
        Schema::create('tcf_vendor_lists', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('version')->unique();
            $table->unsignedTinyInteger('policy_version');
            $table->timestamp('last_updated');
            $table->longText('document');
            $table->longText('translations');
            $table->timestamps();
        });

        // The other lists tcf:sync keeps for the whole installation, one row
        // each: `cmps` is IAB's CMP list (CMP ID => name and deletedDate),
        // checked before a TCF publish, and `atps` Google's ad tech providers
        // for Additional Consent (provider ID => name and privacy URL).
        Schema::create('tcf_lists', function (Blueprint $table) {
            $table->string('name', 8)->primary();
            $table->timestamp('last_updated')->nullable();
            $table->longText('entries');
            $table->timestamps();
        });

        // A project's TCF settings: whether it uses TCF, the GVL vendors the
        // publisher works with and the country whose law applies to the
        // publisher. TCF only reaches the published config when the
        // installation has a CMP ID (config crumb.tcf.cmp_id).
        // `atps` are Google's ad tech providers for Additional Consent, none
        // preselected. `require_consent_purposes` are the publisher
        // restrictions: purposes of 2, 7, 9 and 10 for which flexible vendors
        // must ask for consent instead of relying on legitimate interest. `resurface_link` says the agency confirmed that every page links to
        // the settings (the cookie information embed or a footer link), which
        // stands in for the settings button (0023).
        Schema::create('tcf_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->json('vendors');
            $table->string('publisher_country_code', 2)->nullable();
            $table->json('atps');
            $table->json('require_consent_purposes');
            $table->boolean('resurface_link')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // The operator's switch for a publisher who misuses the CMP: TCF off
        // for one project, or with `project_id` null for every project of the
        // team, until it is lifted. Who and why stay on the row after that.
        Schema::create('tcf_suspensions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->text('reason');
            $table->foreignUlid('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignUlid('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'lifted_at']);
        });

        // ---------------------------------------------------------------
        // Milestone 06, the cookie scanner (docs/contracts/scanner-protocol.md).
        // ---------------------------------------------------------------

        // A worker allowed to pull scan jobs and post results for this
        // install: the hosted ECS task, a self-host's container or a
        // scheduled GitHub Action. Not a team's: one worker serves every team
        // of the install. Only the SHA-256 of the token is stored; the secret
        // signs results and is stored encrypted, because it is read back to
        // verify each signature.
        Schema::create('scanner_installations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 64)->unique();
            $table->char('token_hash', 64)->unique();
            $table->text('secret');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        // How a project is scanned. A missing row means the defaults: weekly,
        // starting from https://<domain>/ for each of its domains.
        Schema::create('scan_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            $table->json('start_urls');
            $table->boolean('weekly')->default(true);
            $table->timestamps();
        });

        // One scan of a project; its id is the job id in the protocol.
        // `pages` is filled when a driver claims it. `result` is the
        // verified result as posted, kept so findings can be traced to the
        // page loads behind them.
        Schema::create('scans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('driver', 24);
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->json('pages');
            $table->foreignUlid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('installation_id')->nullable()->constrained('scanner_installations')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('result')->nullable();
            $table->json('errors');
            $table->unsignedInteger('violations')->default(0);
            $table->timestamps();

            $table->index(['status', 'driver', 'id']);
            $table->index(['project_id', 'id']);
        });

        // What a scan found, one row per cookie (name and domain), storage
        // key or third-party host across every page and pass. Matching to
        // the project's services happens when it is read, so adding a
        // service updates the findings at once; the Open Cookie Database
        // entry and an AI suggestion are stored with the source they came
        // from.
        Schema::create('scan_findings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('scan_id')->constrained('scans')->cascadeOnDelete();
            $table->string('type', 8);
            $table->string('name', 255);
            $table->string('scope', 255)->nullable();
            $table->boolean('before_consent');
            $table->boolean('after_consent');
            $table->json('pages');
            $table->json('details');
            $table->json('ocd')->nullable();
            $table->json('ai')->nullable();
            $table->timestamps();

            $table->index(['scan_id', 'type']);
        });

        // A person who asked for the weekly scan report by email: of one
        // project, or of every project of one client. Exactly one of the two
        // is set. Whether the person may still see a project is checked when
        // the report is sent.
        Schema::create('scan_report_subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('project_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->foreignUlid('client_id')->nullable()->constrained('clients')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'project_id']);
            $table->unique(['user_id', 'client_id']);
        });
        // ---- end of milestone 06 -------------------------------------------

        // Milestone 09, hosted signup (decision 0013, docs/hosted.md). --------

        // One row per address that asked to join or was invited: a waitlist
        // entry until an operator invites it (`invited_at` and a token whose
        // hash is kept), then a signup that creates a team once completed.
        // Not below a team: the team does not exist yet.
        Schema::create('signups', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('agency')->nullable();
            $table->text('note')->nullable();
            $table->string('token_hash', 64)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignUlid('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamps();
        });

        // Which DPA version a team accepted, when, and who clicked. Kept
        // when the person leaves; a new version adds a row.
        Schema::create('dpa_acceptances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('version', 32);
            $table->timestamp('accepted_at');

            $table->unique(['team_id', 'version']);
        });

        // How the admin looks for a team's people: the agency's name, logo,
        // accent and support contact instead of the install's. No row, or a
        // null column, falls back to the install brand (config crumb.brand).
        // The logo is an attachment on this row.
        Schema::create('brandings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->unique()->constrained('teams')->cascadeOnDelete();
            $table->string('name', 64)->nullable();
            $table->foreignUlid('logo_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('accent', 7)->nullable();
            $table->string('support_email')->nullable();
            $table->string('support_url', 2048)->nullable();
            $table->timestamps();
        });

        // Banner experiments (decision 0024): variant b of a project's banner
        // against the main one. At most one per project is a draft or running;
        // stopped ones stay for their results. `theme` is layout, position and
        // tokens; `texts` locale => first-layer text path => override.
        Schema::create('experiments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedTinyInteger('split');
            $table->json('theme');
            $table->json('texts');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('experiments');
        Schema::dropIfExists('brandings');
        Schema::dropIfExists('dpa_acceptances');
        Schema::dropIfExists('signups');
        Schema::dropIfExists('scan_report_subscriptions');
        Schema::dropIfExists('scan_findings');
        Schema::dropIfExists('scans');
        Schema::dropIfExists('scan_settings');
        Schema::dropIfExists('scanner_installations');
        Schema::dropIfExists('tcf_suspensions');
        Schema::dropIfExists('tcf_settings');
        Schema::dropIfExists('tcf_lists');
        Schema::dropIfExists('tcf_vendor_lists');
        Schema::dropIfExists('consent_rollup_cursor');
        Schema::dropIfExists('consent_daily_stats');
        Schema::dropIfExists('consent_settings');
        Schema::dropIfExists('consent_records');
        Schema::dropIfExists('reactive_mutation_ids');
        Schema::dropIfExists('reactive_locks');
        Schema::dropIfExists('reactive_deps');
        Schema::dropIfExists('reactive_subscriptions');
        Schema::dropIfExists('reactive_computations');
        Schema::dropIfExists('install_checks');
        Schema::dropIfExists('publications');
        Schema::dropIfExists('managed_scripts');
        Schema::dropIfExists('services');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('audit_entries');
        Schema::dropIfExists('passkeys');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('phone_verifications');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('saved_views');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('email_changes');
        Schema::dropIfExists('user_sessions');
    }
};
