<?php
/**
 * The installer. Rendered inside the standalone "error" shell so it works before
 * anything else exists.
 *
 * @var array $checks
 * @var array $guessed
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

$blocking = array_filter($checks, static fn (array $c): bool => $c['required'] && !$c['ok']);
?>
<div class="stack" style="margin-top:1.5rem">

    <div class="card card--crested">
        <div class="card__body">
            <p class="eyebrow mb-1">Installation</p>
            <h1 style="font-size:1.55rem;margin-bottom:.4rem">Set up the appointment system</h1>
            <p class="lede" style="font-size:.95rem;max-width:62ch">
                This takes about a minute. The installer will create the database, build the tables,
                load the appointment categories, meeting rooms and message templates, and create your
                administrator account.
            </p>
        </div>
    </div>

    <div class="card">
        <div class="card__head">
            <div>
                <h2>Server requirements</h2>
                <div class="card__head-note">Checked on this server just now.</div>
            </div>
            <?= $blocking === []
                ? Ui::badge('Ready to install', 'ok', 'check-circle')
                : Ui::badge(count($blocking) . ' problem(s) to fix', 'danger', 'alert-circle') ?>
        </div>

        <div class="table-wrap">
            <table class="table table--compact">
                <thead>
                    <tr>
                        <th>Requirement</th>
                        <th>Detected</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($checks as $check): ?>
                    <tr>
                        <td>
                            <span class="cell-primary"><?= Ui::e($check['label']) ?></span>
                            <?php if (!$check['ok']): ?>
                                <span class="cell-sub"><?= Ui::e($check['hint']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="mono small"><?= Ui::e($check['value']) ?></td>
                        <td style="width:1%">
                            <?php if ($check['ok']): ?>
                                <?= Ui::status('confirmed', 'Pass') ?>
                            <?php elseif ($check['required']): ?>
                                <?= Ui::status('declined', 'Required') ?>
                            <?php else: ?>
                                <?= Ui::status('pending', 'Optional') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($blocking !== []): ?>
        <?= Ui::notice(
            'Please resolve the required items above and reload this page. The installer cannot continue until they pass.',
            'danger',
            'Cannot install yet'
        ) ?>
    <?php endif; ?>

    <form class="card" method="post" action="<?= Ui::e(Url::to('/install/run')) ?>" data-ajax="redirect" id="install-form">
        <?= Csrf::field() ?>

        <div class="card__head">
            <div>
                <h2>Installation details</h2>
                <div class="card__head-note">These are saved to the <code class="mono">.env</code> file, outside the web root.</div>
            </div>
        </div>

        <div class="card__body stack">
            <fieldset class="fieldset">
                <legend>Database</legend>

                <div class="field-row field-row--2">
                    <?= Ui::field('db_host', 'Database host', 'text', [
                        'value' => $guessed['db_host'], 'required' => true, 'hint' => 'Usually localhost or 127.0.0.1.',
                    ]) ?>
                    <?= Ui::field('db_port', 'Port', 'number', [
                        'value' => $guessed['db_port'], 'required' => true, 'min' => 1, 'max' => 65535,
                    ]) ?>
                </div>

                <?= Ui::field('db_database', 'Database name', 'text', [
                    'value' => $guessed['db_database'], 'required' => true,
                    'hint'  => 'It will be created if it does not exist. Letters, numbers and underscores only.',
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('db_username', 'Database user', 'text', [
                        'value' => $guessed['db_username'], 'required' => true,
                    ]) ?>
                    <div class="field">
                        <label class="field__label" for="f-db-password">Database password
                            <span class="optional">leave empty if none</span>
                        </label>
                        <div class="input-group">
                            <input class="input" type="password" id="f-db-password" name="db_password" autocomplete="off">
                            <button type="button" class="password-toggle" data-password-toggle="f-db-password"
                                    aria-label="Show password"><?= Ui::icon('eye') ?></button>
                        </div>
                    </div>
                </div>
            </fieldset>

            <fieldset class="fieldset">
                <legend>Application</legend>

                <?= Ui::field('app_url', 'Web address of this system', 'url', [
                    'value' => $guessed['app_url'], 'required' => true,
                    'hint'  => 'Used in emails and QR codes, so it must be the address people actually visit.',
                ]) ?>

                <?= Ui::field('timezone', 'Timezone', 'select', [
                    'value'    => 'Africa/Accra',
                    'required' => true,
                    'options'  => [
                        'Africa/Accra'        => 'Africa/Accra (Ghana)',
                        'Africa/Lagos'        => 'Africa/Lagos',
                        'Africa/Nairobi'      => 'Africa/Nairobi',
                        'Africa/Johannesburg' => 'Africa/Johannesburg',
                        'Europe/London'       => 'Europe/London',
                        'UTC'                 => 'UTC',
                    ],
                    'hint' => 'All appointment times are shown in this timezone.',
                ]) ?>
            </fieldset>

            <fieldset class="fieldset">
                <legend>Administrator account</legend>

                <div class="field-row field-row--2">
                    <?= Ui::field('first_name', 'First name', 'text', ['required' => true]) ?>
                    <?= Ui::field('last_name', 'Surname', 'text', ['required' => true]) ?>
                </div>

                <?= Ui::field('admin_email', 'Email address', 'email', [
                    'required' => true, 'hint' => 'You will sign in with this address.',
                    'attributes' => ['autocomplete' => 'username'],
                ]) ?>

                <div class="field-row field-row--2">
                    <div class="field">
                        <label class="field__label" for="f-admin-password">Password <span class="req">*</span></label>
                        <p class="field__hint">At least 10 characters, with a capital letter and a number.</p>
                        <div class="input-group">
                            <input class="input" type="password" id="f-admin-password" name="admin_password"
                                   required data-strength autocomplete="new-password">
                            <button type="button" class="password-toggle" data-password-toggle="f-admin-password"
                                    aria-label="Show password"><?= Ui::icon('eye') ?></button>
                        </div>
                    </div>

                    <?= Ui::field('admin_password_confirmation', 'Confirm password', 'password', [
                        'required' => true, 'attributes' => ['autocomplete' => 'new-password'],
                    ]) ?>
                </div>
            </fieldset>

            <fieldset class="fieldset">
                <legend>Demonstration data</legend>

                <label class="check">
                    <input type="checkbox" name="seed_demo" value="1" checked>
                    <span class="check__text">
                        <span class="check__title">Load demonstration data</span>
                        <span class="check__hint">
                            Creates a demo Secretary, Vice-Chancellor, administrator and staff member, a set of
                            visitors, and appointments across the past and coming weeks — so you can see the
                            system working. Everything is clearly labelled and can be removed later from
                            Settings, or with <code class="mono">php bin/console.php demo:purge</code>.
                        </span>
                    </span>
                </label>
            </fieldset>
        </div>

        <div class="card__foot row row--between">
            <span class="small muted">Nothing is written until you press Install.</span>
            <button type="submit" class="btn btn--primary btn--lg" <?= $blocking !== [] ? 'disabled' : '' ?>>
                <?= Ui::icon('database') ?><span>Install the system</span>
            </button>
        </div>
    </form>

    <div class="card card--tint">
        <div class="card__body">
            <h3 class="mb-1" style="font-size:.92rem">Installing by command line instead</h3>
            <p class="small subtle mb-2">
                If you prefer, copy <code class="mono">.env.example</code> to <code class="mono">.env</code>,
                fill in the database details and run:
            </p>
            <pre class="mono small" style="background:var(--surface-3);border:1px solid var(--line);border-radius:var(--r-sm);padding:.8rem;overflow-x:auto;margin:0">php bin/console.php install
php bin/console.php seed:demo        # optional</pre>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('install-form');
    if (!form) return;

    form.addEventListener('ajax:success', function (event) {
        var summary = (event.detail && event.detail.summary) || {};
        var lines = [];

        if (summary.migrations) lines.push(summary.migrations.length + ' migration file(s) applied');
        if (summary.seed) lines.push('reference data loaded');
        if (summary.demo && !summary.demo.error) lines.push('demonstration data created');

        window.EAMS.Toast.success('Installed successfully — ' + lines.join(', ') + '. Taking you to the sign-in page.',
            'Ready to use');
    });
});
</script>
