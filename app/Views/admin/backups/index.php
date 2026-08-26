<?php
/**
 * @var array $backups
 * @var array $statistics
 * @var int   $retention
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Backups'],
        ]) ?>
        <h1>Backups</h1>
        <p class="page-head__meta">
            A complete SQL dump of the database, written to <code class="mono">storage/backups</code>.
            Files older than <?= (int) $retention ?> days are cleared automatically.
        </p>
    </div>

    <div class="page-head__actions">
        <form method="post" action="<?= Ui::e(Url::to('/admin/backups')) ?>" data-loading>
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn--primary">
                <?= Ui::icon('database') ?><span>Take a backup now</span>
            </button>
        </form>
    </div>
</div>

<div class="stack">
    <?php if ($backups === []): ?>
        <?= Ui::notice(
            'No backup has been taken. Take one now, and arrange for the scheduled task to take them regularly.',
            'danger',
            'The database is not backed up'
        ) ?>
    <?php elseif ($backups[0]['created'] < time() - (7 * 86400)): ?>
        <?= Ui::notice(
            'The most recent backup was taken ' . Ui::e(Dates::relative(gmdate('Y-m-d H:i:s', $backups[0]['created'])))
            . '. Consider taking one now.',
            'warn',
            'Backups are getting old'
        ) ?>
    <?php endif; ?>

    <section class="stat-row">
        <div class="stat <?= $backups === [] ? 'stat--danger' : 'stat--ok' ?>">
            <span class="stat__label"><?= Ui::icon('database') ?>Backups kept</span>
            <span class="stat__value"><?= (int) $statistics['count'] ?></span>
            <span class="stat__note"><?= Ui::bytes((int) $statistics['total_size']) ?> on disk</span>
        </div>
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('table') ?>Tables</span>
            <span class="stat__value"><?= (int) $statistics['table_count'] ?></span>
            <span class="stat__note">database is <?= Ui::bytes((int) $statistics['db_size']) ?></span>
        </div>
        <div class="stat stat--info">
            <span class="stat__label"><?= Ui::icon('clock') ?>Most recent</span>
            <span class="stat__value" style="font-size:1.05rem">
                <?= $statistics['latest'] === null
                    ? 'Never'
                    : Ui::e(Dates::relative(gmdate('Y-m-d H:i:s', $statistics['latest']['created']))) ?>
            </span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('history') ?>Kept for</span>
            <span class="stat__value"><?= (int) $retention ?><small> days</small></span>
        </div>
    </section>

    <div class="grid grid--sidebar-right">
        <div class="card card--flush">
            <div class="card__head">
                <h2>Backup files</h2>
                <span class="small muted"><?= count($backups) ?></span>
            </div>

            <?php if ($backups === []): ?>
                <?= Ui::empty(
                    'No backups yet',
                    'Press "Take a backup now" above to create the first one.',
                    'database'
                ) ?>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--responsive">
                        <thead><tr><th>File</th><th>Taken</th><th class="is-numeric">Size</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($backups as $backup): ?>
                            <tr>
                                <td data-label="File">
                                    <span class="mono small"><?= Ui::e($backup['name']) ?></span>
                                </td>
                                <td data-label="Taken">
                                    <span class="cell-primary">
                                        <?= Ui::e(Dates::humanStamp(gmdate('Y-m-d H:i:s', $backup['created']))) ?>
                                    </span>
                                    <span class="cell-sub">
                                        <?= Ui::e(Dates::relative(gmdate('Y-m-d H:i:s', $backup['created']))) ?>
                                    </span>
                                </td>
                                <td class="is-numeric" data-label="Size"><?= Ui::bytes((int) $backup['size']) ?></td>
                                <td class="is-actions" data-label="">
                                    <div class="row-actions">
                                        <a class="icon-btn" title="Download" aria-label="Download"
                                           href="<?= Ui::e(Url::to('/admin/backups/' . rawurlencode($backup['name']) . '/download')) ?>">
                                            <?= Ui::icon('download') ?>
                                        </a>
                                        <form method="post"
                                              action="<?= Ui::e(Url::to('/admin/backups/' . rawurlencode($backup['name']) . '/delete')) ?>"
                                              onsubmit="return confirm('Delete this backup file?')">
                                            <?= Csrf::field() ?>
                                            <button type="submit" class="icon-btn" title="Delete" aria-label="Delete">
                                                <?= Ui::icon('trash') ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>What is and is not included</h2></div>
                <div class="card__body">
                    <p class="small subtle mb-2">
                        <strong>Included:</strong> every table — appointments, visitors, users, settings, templates
                        and the whole activity log — as a plain SQL file you can restore with
                        <code class="mono">mysql</code> or phpMyAdmin.
                    </p>
                    <p class="small subtle mb-0">
                        <strong>Not included:</strong> uploaded documents in <code class="mono">storage/uploads</code>
                        and the <code class="mono">.env</code> file. Those must be part of your file-level backup —
                        a database backup alone will not restore the attachments.
                    </p>
                </div>
            </section>

            <section class="card">
                <div class="card__head"><h2>Automatic backups</h2></div>
                <div class="card__body">
                    <p class="small subtle mb-2">
                        Add <code class="mono">--backup</code> to the daily maintenance task:
                    </p>
                    <pre class="mono tiny" style="background:var(--surface-3);border:1px solid var(--line);
                         border-radius:var(--r-sm);padding:.6rem;overflow-x:auto;margin:0">php bin/console.php maintenance:run --backup</pre>
                    <p class="tiny muted mt-2 mb-0">
                        Or take one on its own with <code class="mono">php bin/console.php backup:create</code>.
                    </p>
                </div>
            </section>

            <?php if ($statistics['tables'] !== []): ?>
                <section class="card">
                    <div class="card__head"><h2>Largest tables</h2></div>
                    <div class="card__body card__body--tight">
                        <?php foreach (array_slice($statistics['tables'], 0, 8) as $table): ?>
                            <div class="row row--between small" style="padding:.28rem .4rem">
                                <span class="mono"><?= Ui::e($table['name']) ?></span>
                                <span class="muted"><?= Ui::bytes((int) $table['bytes']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
