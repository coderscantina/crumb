<?php

declare(strict_types=1);

/**
 * The installer's one template. Colours and controls are the admin's tokens
 * (resources/js/assets/css/app.css), copied because the Vite build is not
 * read before the app is installed.
 *
 * @var Page $page
 */

use Crumb\Installer\Page;

$steps = ['check' => 'Check', 'configure' => 'Settings', 'done' => 'Done'];
$titles = [
    'check' => 'Install crumb',
    'configure' => 'Settings',
    'done' => 'crumb is installed',
    'installed' => 'crumb is installed already',
];

$field = function (string $name, string $label, string $type = 'text', string $hint = '', string $autocomplete = 'off') use ($page): void {
    $error = $page->error($name);
    $required = $hint === '' || ! str_starts_with($hint, 'Optional') ? ' required' : ''; ?>
    <div class="field<?= $error ? ' has-error' : '' ?>">
        <label for="<?= $name ?>"><?= Page::e($label) ?></label>
        <input id="<?= $name ?>" name="<?= $name ?>" type="<?= $type ?>" value="<?= $page->value($name) ?>" autocomplete="<?= $autocomplete ?>"<?= $required ?><?= $page->invalid($name) ?>>
        <?php if ($hint !== '') { ?><p class="hint"><?= Page::e($hint) ?></p><?php } ?>
        <?php if ($error) { ?><p class="error" id="<?= $name ?>-error"><?= $error ?></p><?php } ?>
    </div>
<?php };
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= Page::e($titles[$page->view]) ?> · crumb</title>
<style>
:root {
  color-scheme: light dark;
  --sidebar: oklch(93.2% 0.008 278.6);
  --surface: oklch(96.6% 0.004 278.6);
  --card: #fff;
  --elevated: #fff;
  --fill: oklch(93.2% 0.008 278.6);
  --input-border: oklch(86.4% 0.012 279);
  --border: oklch(93.2% 0.008 278.6);
  --primary: oklch(20.63% 0.008 277.83);
  --foreground: oklch(39.21% 0.024 278.04);
  --muted: oklch(47.78% 0.032 277.85);
  --accent: oklch(56.55% 0.143 246.33);
  --accent-hover: oklch(49.47% 0.123 246.18);
  --accent-foreground: #fff;
  --ring: oklch(56.55% 0.143 246.33);
  --destructive-foreground: oklch(44.4% 0.177 26.899);
  --destructive-background: oklch(88.5% 0.062 18.334);
}
@media (prefers-color-scheme: dark) {
  :root {
    --sidebar: oklch(15.15% 0.004 285.34);
    --surface: oklch(17.89% 0.006 281);
    --card: oklch(17.89% 0.006 281);
    --elevated: oklch(17.89% 0.006 281);
    --fill: oklch(20.63% 0.008 277.83);
    --input-border: oklch(34.38% 0.024 277.9);
    --border: oklch(23.38% 0.011 277.8);
    --primary: oklch(96.6% 0.004 278.6);
    --foreground: oklch(74.2% 0.024 278.9);
    --muted: oklch(65.24% 0.032 278.37);
    --accent: oklch(66.71% 0.161 245.54);
    --accent-hover: oklch(75.76% 0.121 240.02);
    --accent-foreground: oklch(15.15% 0.004 285.34);
    --ring: oklch(75.76% 0.121 240.02);
    --destructive-foreground: oklch(88.5% 0.062 18.334);
    --destructive-background: oklch(44.4% 0.177 26.899);
  }
}
* { box-sizing: border-box; }
html { background: var(--surface); }
body { margin: 0; font: 15px/24px ui-sans-serif, system-ui, sans-serif; color: var(--foreground); background: var(--surface); }
main { max-width: 40rem; margin: 0 auto; padding: 32px 16px 64px; }
header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 28px; }
.brand { display: flex; align-items: center; gap: 10px; color: var(--primary); font-size: 17px; font-weight: 600; }
ol.steps { display: flex; gap: 4px; margin: 0; padding: 4px; list-style: none; background: var(--fill); border-radius: 10px; font-size: 13px; line-height: 20px; }
ol.steps li { padding: 4px 10px; border-radius: 7px; color: var(--muted); }
ol.steps li[aria-current] { background: var(--elevated); color: var(--primary); font-weight: 500; box-shadow: 0 1px 2px rgb(0 0 0 / .12), inset 0 0 0 1px var(--border); }
h1 { margin: 0 0 6px; color: var(--primary); font-size: 24px; line-height: 32px; font-weight: 600; }
.lead { margin: 0 0 24px; }
section { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 20px; margin-bottom: 16px; }
fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
legend, h2 { padding: 0; margin: 0 0 4px; color: var(--primary); font-size: 15px; font-weight: 600; }
section > p, fieldset > p { margin: 0 0 16px; color: var(--muted); font-size: 13px; line-height: 20px; }
.grid { display: grid; gap: 14px; }
@media (min-width: 40rem) { .grid.two { grid-template-columns: 1fr 1fr; } .grid.host { grid-template-columns: 1fr 7rem; } }
label { display: block; margin-bottom: 4px; color: var(--primary); font-size: 13px; line-height: 20px; font-weight: 500; }
input[type=text], input[type=url], input[type=email], input[type=password], input[type=number] {
  width: 100%; height: 38px; padding: 0 12px; border: 1px solid transparent; border-radius: 10px;
  background: var(--fill); color: var(--primary); font: inherit;
}
input:focus-visible { outline: none; border-color: var(--ring); box-shadow: 0 0 0 1px var(--ring); }
.has-error input { border-color: var(--destructive-foreground); }
.hint { margin: 4px 0 0; color: var(--muted); font-size: 13px; line-height: 20px; }
.error { margin: 4px 0 0; color: var(--destructive-foreground); font-size: 13px; line-height: 20px; }
/* The admin's segmented control: a filled track, the chosen segment raised on it. */
.choices { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; margin-bottom: 14px; border-radius: 10px; background: var(--fill); }
.choice { position: relative; margin: 0; }
.choice input { position: absolute; opacity: 0; }
.choice span { display: block; padding: 4px 10px; border-radius: 7px; color: var(--muted); font-size: 13px; line-height: 20px; font-weight: 400; cursor: pointer; }
.choice input:checked + span { background: var(--elevated); color: var(--primary); font-weight: 500; box-shadow: 0 1px 2px rgb(0 0 0 / .12), inset 0 0 0 1px var(--border); }
.choice input:focus-visible + span { outline: 2px solid var(--ring); outline-offset: 2px; }
form:has(#db-sqlite:checked) .mysql { display: none; }
form:has(#mail-sendmail:checked) .smtp, form:has(#mail-log:checked) .smtp { display: none; }
ul.checks { list-style: none; margin: 0; padding: 0; }
ul.checks li { display: grid; grid-template-columns: 20px 1fr; gap: 10px; padding: 10px 0; border-top: 1px solid var(--border); }
ul.checks li:first-child { border-top: 0; padding-top: 0; }
ul.checks strong { color: var(--primary); font-weight: 500; }
ul.checks p { margin: 2px 0 0; color: var(--muted); font-size: 13px; line-height: 20px; }
.ok { color: var(--muted); }
.bad { color: var(--destructive-foreground); }
.alert ul { margin: 6px 0 0; padding-left: 18px; }
.alert a { color: inherit; }
/* As the admin's alert: a tint of the tone with a hairline of it, flat. */
.alert { margin: 0 0 16px; padding: 12px 14px; border: 1px solid color-mix(in oklch, var(--destructive-foreground) 40%, transparent); border-radius: 10px; background: color-mix(in oklch, var(--destructive-background) 10%, transparent); color: var(--destructive-foreground); font-size: 13px; line-height: 20px; overflow-wrap: anywhere; }
.actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
.button { display: inline-flex; align-items: center; height: 38px; padding: 0 16px; border: 0; border-radius: 10px; background: var(--accent); color: var(--accent-foreground); font: inherit; font-weight: 500; text-decoration: none; cursor: pointer; }
.button:hover { background: var(--accent-hover); }
.button:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.button[aria-disabled] { opacity: .5; pointer-events: none; }
pre { margin: 8px 0 0; padding: 12px 14px; border-radius: 10px; background: var(--fill); color: var(--primary); font: 13px/20px ui-monospace, SFMono-Regular, Menlo, monospace; white-space: pre-wrap; overflow-wrap: anywhere; }
.visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
section p.body { color: var(--foreground); font-size: 15px; line-height: 24px; margin: 0 0 8px; }
</style>
</head>
<body>
<main>
<header>
    <div class="brand"><?= $page->mark ?> crumb</div>
    <?php if (isset($steps[$page->view])) { ?>
    <ol class="steps" aria-label="Install steps">
        <?php foreach ($steps as $key => $label) { ?>
        <li<?= $key === $page->view ? ' aria-current="step"' : '' ?>><?= $label ?></li>
        <?php } ?>
    </ol>
    <?php } ?>
</header>

<h1><?= Page::e($titles[$page->view]) ?></h1>

<?php if ($page->view === 'check') {
    $checks = $page->data['checks'];
    $passed = ! in_array(false, array_column($checks, 'ok'), true); ?>
    <p class="lead"><?= $passed
        ? 'This host has everything crumb needs. Next you enter the database, the mail server and your own account.'
        : 'Fix what is marked below, then reload this page.' ?></p>
    <section aria-labelledby="checks-title">
        <h2 id="checks-title">This host</h2>
        <p>Read from PHP <?= Page::e(PHP_VERSION) ?> on <?= Page::e(PHP_OS_FAMILY) ?>.</p>
        <ul class="checks">
            <?php foreach ($checks as $check) { ?>
            <li>
                <span class="<?= $check['ok'] ? 'ok' : 'bad' ?>" aria-hidden="true"><?= $check['ok'] ? '✓' : '✗' ?></span>
                <div>
                    <strong><?= Page::e($check['label']) ?></strong><span class="visually-hidden"><?= $check['ok'] ? '' : ': missing' ?></span>
                    <?php if (! $check['ok']) { ?><p><?= Page::e($check['detail']) ?></p><?php } ?>
                </div>
            </li>
            <?php } ?>
        </ul>
    </section>
    <div class="actions">
        <a class="button" href="?step=configure"<?= $passed ? '' : ' aria-disabled="true" tabindex="-1"' ?>>Continue</a>
    </div>
<?php } ?>

<?php if ($page->view === 'configure') { ?>
    <p class="lead">crumb writes these settings into the file .env in its folder. You can change them there later.</p>
    <?php if ($error = $page->error('form')) { ?><p class="alert" role="alert"><?= $error ?></p><?php } ?>
    <?php $fields = array_diff_key($page->errors, ['form' => true, 'db_connection' => true]);
    if ($fields !== []) { ?>
    <div class="alert" role="alert">
        <strong>Nothing was installed. <?= count($fields) === 1 ? 'One field needs' : count($fields).' fields need' ?> another look:</strong>
        <ul>
            <?php foreach ($fields as $name => $message) { ?>
            <li><a href="#<?= Page::e($name) ?>"><?= Page::e($message) ?></a></li>
            <?php } ?>
        </ul>
    </div>
    <?php } ?>
    <form method="post" action="?step=configure" novalidate>
        <input type="hidden" name="_token" value="<?= Page::e($page->token) ?>">

        <section>
            <h2>Setup code</h2>
            <p>This proves you have the host's files, so nobody else who opens this address first can install crumb and become its owner. The installer wrote the code to <code>storage/app/setup/setup-code.txt</code> in the crumb folder. Open that file with your FTP program or the host's file manager and copy the code.</p>
            <?php $field('setup_code', 'Setup code', 'text', 'Three groups of six letters and digits, such as 1a2b3c-4d5e6f-7a8b9c.'); ?>
        </section>

        <section>
            <h2>Address</h2>
            <p>Where crumb's admin and the published banners are reached.</p>
            <?php $field('app_url', 'URL', 'url', 'With https:// for a live install.', 'url'); ?>
        </section>

        <section>
            <fieldset>
                <legend>Database</legend>
                <p>An empty database. The consent records your clients may need as proof live here, so back it up.</p>
                <div class="choices" role="radiogroup" aria-label="Database">
                    <label class="choice"><input type="radio" id="db-mysql" name="db_connection" value="mysql"<?= $page->checked('db_connection', 'mysql') ?>><span>MySQL or MariaDB</span></label>
                    <label class="choice"><input type="radio" id="db-sqlite" name="db_connection" value="sqlite"<?= $page->checked('db_connection', 'sqlite') ?>><span>SQLite file</span></label>
                </div>
                <?php if ($error = $page->error('db_connection')) { ?><p class="alert" role="alert" id="db_connection-error"><?= $error ?></p><?php } ?>
                <div class="grid mysql">
                    <div class="grid host">
                        <?php $field('db_host', 'Server'); ?>
                        <?php $field('db_port', 'Port', 'number'); ?>
                    </div>
                    <?php $field('db_database', 'Database name'); ?>
                    <div class="grid two">
                        <?php $field('db_username', 'User', 'text', '', 'username'); ?>
                        <?php $field('db_password', 'Password', 'password', 'Optional when the user has none.', 'new-password'); ?>
                    </div>
                </div>
            </fieldset>
        </section>

        <section>
            <fieldset>
                <legend>Mail</legend>
                <p>Invites, password resets and scan alerts go out by mail.</p>
                <div class="choices" role="radiogroup" aria-label="Mail">
                    <label class="choice"><input type="radio" id="mail-smtp" name="mail_mailer" value="smtp"<?= $page->checked('mail_mailer', 'smtp') ?>><span>SMTP server</span></label>
                    <label class="choice"><input type="radio" id="mail-sendmail" name="mail_mailer" value="sendmail"<?= $page->checked('mail_mailer', 'sendmail') ?>><span>The host's sendmail</span></label>
                    <label class="choice"><input type="radio" id="mail-log" name="mail_mailer" value="log"<?= $page->checked('mail_mailer', 'log') ?>><span>No mail, log only</span></label>
                </div>
                <div class="grid">
                    <div class="grid host smtp">
                        <?php $field('mail_host', 'Server'); ?>
                        <?php $field('mail_port', 'Port', 'number'); ?>
                    </div>
                    <div class="grid two smtp">
                        <?php $field('mail_username', 'User', 'text', 'Optional.', 'username'); ?>
                        <?php $field('mail_password', 'Password', 'password', 'Optional.', 'new-password'); ?>
                    </div>
                    <?php $field('mail_from', 'Send from', 'email', 'Such as crumb@example.com.', 'email'); ?>
                </div>
            </fieldset>
        </section>

        <section>
            <h2>Your account</h2>
            <p>The first owner of the install. Everyone else joins by invite.</p>
            <div class="grid">
                <?php $field('name', 'Name', 'text', '', 'name'); ?>
                <?php $field('email', 'Email', 'email', '', 'email'); ?>
                <div class="grid two">
                    <?php $field('password', 'Password', 'password', '', 'new-password'); ?>
                    <?php $field('password_confirmation', 'Password again', 'password', '', 'new-password'); ?>
                </div>
            </div>
        </section>

        <div class="actions">
            <button class="button" type="submit">Install</button>
        </div>
    </form>
<?php } ?>

<?php if ($page->view === 'done') {
    $url = (string) $page->data['url'];
    $base = (string) $page->data['base']; ?>
    <p class="lead">The database is set up and your account is ready. This installer is locked now and cannot run again.</p>
    <section>
        <h2>Add the cron line</h2>
        <p class="body">In your host's cron settings, run this every minute. It sends mail, runs the scheduled scans and deletes consent records past their retention. Without it no mail leaves.</p>
        <pre><?= Page::e('* * * * * cd '.$base.' && php artisan schedule:run >> /dev/null 2>&1') ?></pre>
        <p class="hint">Use the host's command for PHP 8.5 if plain php is an older version, for example php85 or /usr/bin/php8.5.</p>
    </section>
    <section>
        <h2>Back up .env</h2>
        <p class="body">The file .env in the crumb folder holds the app key. Without it, sessions and the stored scanner secrets cannot be read.</p>
    </section>
    <div class="actions">
        <a class="button" href="<?= Page::e($url.'/login') ?>">Sign in</a>
    </div>
<?php } ?>

<?php if ($page->view === 'installed') { ?>
    <p class="lead"><?= Page::e((string) ($page->data['reason'] ?? 'This folder holds a crumb install, so the installer does not run.')) ?></p>
    <section>
        <p class="body">To upgrade, upload the new version over the old one and sign in as an owner; crumb asks to update the database. To start over, remove the old install's files and database first.</p>
    </section>
<?php } ?>
</main>
</body>
</html>
