<?php
/**
 * A read-only picture of the installation, for support conversations.
 *
 * @var array $php
 * @var array $extensions
 * @var array $writable
 * @var array $database
 * @var array $application
 * @var array $migrations
 * @var array $scheduled
 */

use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;

$pending = array_filter($migrations, static fn (array $m): bool => $m['ran_at'] === null);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Diagnostics'],
        ]) ?>
        <h1>Diagnostics</h1>
        <p class="page-head__meta">
            Everything the IT Directorate needs when something is not behaving. Nothing here can be changed.
        </p>
    </div>

    <div class="page-head__actions">
        <button type="button" class="btn btn--secondary" onclick="window.print()">
            <?= Ui::icon('printer') ?><span>Print</span>
        </button>
    </div>
</div>

<div class="stack">
    <?php if ($application['debug'] && $application['env'] === 'production'): ?>
        <?= Ui::notice(
            'Debug mode is on while the environment is set to production. Stack traces may be shown to users. '
            . 'Set APP_DEBUG=false in the .env file.',
            'danger',
            'Debug mode is on in production'
        ) ?>
    <?php endif; ?>

    <?php if ($pending !== []): ?>
        <?= Ui::notice(
            count($pending) . ' migration file(s) have not been applied. Run '
            . '<code class="mono">php bin/console.php migrate</code>.',
            'warn',
            'Pending migrations',
            true
        ) ?>
    <?php endif; ?>

    <div class="grid grid--2">
        <section class="card">
            <div class="card__head"><h2>Application</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Environment</dt>
                    <dd><?= Ui::badge($application['env'], $application['env'] === 'production' ? 'ok' : 'warn') ?></dd>
                    <dt>Debug mode</dt>
                    <dd><?= $application['debug'] ? Ui::badge('On', 'danger') : Ui::badge('Off', 'ok') ?></dd>
                    <dt>Application key</dt>
                    <dd><?= $application['key_set'] ? Ui::badge('Set', 'ok') : Ui::badge('Not set', 'danger') ?></dd>
                    <dt>Base URL</dt>
                    <dd class="mono small"><?= Ui::e($application['url']) ?></dd>
                    <dt>Timezone</dt>
                    <dd><?= Ui::e($application['timezone']) ?></dd>
                    <dt>Mail driver</dt>
                    <dd><?= Ui::badge($application['mail'], $application['mail'] === 'smtp' ? 'ok' : 'warn') ?></dd>
                    <dt>SMS driver</dt>
                    <dd><?= Ui::badge($application['sms'], 'ghost') ?></dd>
                    <dt>Secure cookies</dt>
                    <dd><?= $application['secure_session'] ? Ui::badge('On', 'ok') : Ui::badge('Off', 'warn') ?></dd>
                </dl>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2>PHP</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Version</dt><dd class="mono"><?= Ui::e($php['version']) ?></dd>
                    <dt>Interface</dt><dd class="mono"><?= Ui::e($php['sapi']) ?></dd>
                    <dt>Memory limit</dt><dd class="mono"><?= Ui::e($php['memory_limit']) ?></dd>
                    <dt>Max execution</dt><dd class="mono"><?= Ui::e($php['max_execution']) ?>s</dd>
                    <dt>Upload limit</dt><dd class="mono"><?= Ui::e($php['upload_max']) ?></dd>
                    <dt>POST limit</dt><dd class="mono"><?= Ui::e($php['post_max']) ?></dd>
                    <dt>display_errors</dt>
                    <dd><?= $php['display_errors'] === '' || $php['display_errors'] === '0'
                        ? Ui::badge('Off', 'ok') : Ui::badge('On', 'danger') ?></dd>
                    <dt>Server timezone</dt><dd class="mono"><?= Ui::e($php['timezone']) ?></dd>
                </dl>
            </div>
        </section>
    </div>

    <div class="grid grid--2">
        <section class="card">
            <div class="card__head"><h2>Extensions</h2></div>
            <div class="card__body">
                <div class="stack stack--tight">
                    <?php
                    $required = ['pdo_mysql' => true, 'mbstring' => true, 'openssl' => true, 'json' => true,
                                 'gd' => false, 'curl' => false, 'fileinfo' => false, 'zip' => false, 'intl' => false];
                    ?>
                    <?php foreach ($extensions as $name => $loaded): ?>
                        <div class="row row--between small">
                            <span class="mono"><?= Ui::e($name) ?></span>
                            <?php if ($loaded): ?>
                                <?= Ui::status('confirmed', 'Loaded') ?>
                            <?php elseif ($required[$name] ?? false): ?>
                                <?= Ui::status('declined', 'Required — missing') ?>
                            <?php else: ?>
                                <?= Ui::status('cancelled', 'Not installed') ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-3">
                    <p class="tiny muted mb-0">
                        <strong>zip</strong> and <strong>intl</strong> are not required: Excel export writes its own
                        ZIP container, and dates are formatted without intl.
                    </p>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2>Writable directories</h2></div>
            <div class="card__body">
                <div class="stack stack--tight">
                    <?php foreach ($writable as $dir => $ok): ?>
                        <div class="row row--between small">
                            <span class="mono"><?= Ui::e($dir) ?></span>
                            <?= $ok ? Ui::status('confirmed', 'Writable') : Ui::status('declined', 'Not writable') ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </div>

    <div class="grid grid--2">
        <section class="card">
            <div class="card__head"><h2>Scheduled work</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Reminders due now</dt>
                    <dd>
                        <?= (int) $scheduled['reminders_due'] ?>
                        <?php if ((int) $scheduled['reminders_due'] > 15): ?>
                            <span class="cell-sub" style="color:var(--danger)">
                                A backlog this size means the task is not running.
                            </span>
                        <?php endif; ?>
                    </dd>
                    <dt>Reminders queued</dt><dd><?= (int) $scheduled['reminders_queued'] ?></dd>
                    <dt>Activity log entries</dt><dd><?= number_format((int) $scheduled['audit_entries']) ?></dd>
                    <dt>Last recorded action</dt>
                    <dd><?= $scheduled['last_audit'] === ''
                        ? '—' : Ui::e(Dates::humanStamp((string) $scheduled['last_audit'])) ?></dd>
                    <dt>Last backup</dt>
                    <dd><?= $scheduled['last_backup'] === null
                        ? '<span style="color:var(--danger)">Never</span>'
                        : Ui::e(Dates::relative(gmdate('Y-m-d H:i:s', $scheduled['last_backup']['created']))) ?></dd>
                </dl>

                <div class="divider divider--soft"></div>

                <p class="eyebrow mb-1">The task that should be scheduled</p>
                <pre class="mono tiny" style="background:var(--surface-3);border:1px solid var(--line);
                     border-radius:var(--r-sm);padding:.6rem;overflow-x:auto;margin:0">*/15 * * * * php <?= Ui::e(\App\Core\Path::root('bin/console.php')) ?> maintenance:run</pre>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2>Database</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Server</dt><dd class="mono small"><?= Ui::e($database['server']) ?></dd>
                    <dt>Database</dt><dd class="mono"><?= Ui::e($database['name']) ?></dd>
                    <dt>Tables</dt><dd><?= count($database['tables']) ?></dd>
                    <dt>Total size</dt><dd><?= Ui::bytes((int) $database['size']) ?></dd>
                    <dt>Queries this request</dt><dd><?= (int) $database['queries'] ?></dd>
                </dl>
            </div>
        </section>
    </div>

    <section class="card card--flush">
        <div class="card__head">
            <div>
                <h2>Migrations</h2>
                <div class="card__head-note">Each schema file, and whether it has been applied.</div>
            </div>
            <?= $pending === [] ? Ui::badge('Up to date', 'ok') : Ui::badge(count($pending) . ' pending', 'warn') ?>
        </div>

        <div class="table-wrap">
            <table class="table table--compact table--responsive">
                <thead><tr><th>Migration</th><th>Applied</th></tr></thead>
                <tbody>
                <?php foreach ($migrations as $migration): ?>
                    <tr class="<?= $migration['ran_at'] === null ? 'is-flagged' : '' ?>">
                        <td data-label="Migration"><span class="mono small"><?= Ui::e($migration['migration']) ?></span></td>
                        <td data-label="Applied">
                            <?= $migration['ran_at'] === null
                                ? Ui::status('pending', 'Not applied')
                                : Ui::e(Dates::humanStamp((string) $migration['ran_at'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card card--flush">
        <div class="card__head"><h2>Tables</h2></div>
        <div class="table-wrap">
            <table class="table table--compact table--responsive">
                <thead><tr><th>Table</th><th class="is-numeric">Rows (approx.)</th><th class="is-numeric">Size</th></tr></thead>
                <tbody>
                <?php foreach ($database['tables'] as $table): ?>
                    <tr>
                        <td data-label="Table"><span class="mono small"><?= Ui::e($table['name']) ?></span></td>
                        <td class="is-numeric" data-label="Rows"><?= number_format((int) $table['rows_estimate']) ?></td>
                        <td class="is-numeric" data-label="Size"><?= Ui::bytes((int) $table['bytes']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
