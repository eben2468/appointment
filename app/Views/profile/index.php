<?php
/**
 * @var array $user
 * @var array $departments
 * @var array $activity
 * @var array $statistics
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'My profile']]) ?>
        <h1>My profile</h1>
        <p class="page-head__meta">
            <?= Ui::e($user['role_name']) ?>
            <?php if (!empty($user['department_name'])): ?>
                <span class="dot-sep">·</span><?= Ui::e($user['department_name']) ?>
            <?php endif; ?>
            <span class="dot-sep">·</span>
            joined <?= Ui::e(Dates::shortDate(substr((string) $user['created_at'], 0, 10))) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/profile/security')) ?>">
            <?= Ui::icon('shield') ?><span>Password and security</span>
        </a>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <form class="card" method="post" action="<?= Ui::e(Url::to('/profile')) ?>" data-loading data-guard>
        <?= Csrf::field() ?>

        <div class="card__head"><h2>Your details</h2></div>

        <div class="card__body">
            <div class="field-row field-row--2">
                <?= Ui::field('first_name', 'First name', 'text', [
                    'required' => true, 'value' => (string) $user['first_name'], 'errors' => $errors,
                ]) ?>
                <?= Ui::field('last_name', 'Surname', 'text', [
                    'required' => true, 'value' => (string) $user['last_name'], 'errors' => $errors,
                ]) ?>
            </div>

            <div class="field">
                <label class="field__label" for="profile-email">Email address</label>
                <input class="input" type="email" id="profile-email" value="<?= Ui::e($user['email']) ?>" readonly>
                <p class="field__hint">
                    Your sign-in address can only be changed by an administrator, so that the audit trail stays intact.
                </p>
            </div>

            <div class="field-row field-row--2">
                <?= Ui::field('phone', 'Telephone', 'tel', [
                    'value' => (string) ($user['phone'] ?? ''), 'errors' => $errors, 'optional' => true,
                ]) ?>
                <?= Ui::field('job_title', 'Job title', 'text', [
                    'value' => (string) ($user['job_title'] ?? ''), 'errors' => $errors, 'optional' => true,
                ]) ?>
            </div>

            <?= Ui::field('department_id', 'Department', 'select', [
                'value'   => (string) ($user['department_id'] ?? ''),
                'errors'  => $errors,
                'options' => ['' => 'Not stated'] + array_column($departments, 'name', 'id'),
            ]) ?>

            <div class="divider"></div>

            <p class="eyebrow mb-2">How the system contacts you</p>

            <?= Ui::switchField('notify_email', 'Send me email notifications',
                (int) $user['notify_email'] === 1,
                'New requests, cancellations and daily briefs. In-app notifications are always shown.') ?>

            <?= Ui::switchField('notify_sms', 'Send me SMS notifications',
                (int) $user['notify_sms'] === 1,
                'Only used if SMS is switched on in Settings and your number is recorded above.') ?>
        </div>

        <div class="card__foot row row--end">
            <button type="submit" class="btn btn--primary">
                <?= Ui::icon('check') ?><span>Save my details</span>
            </button>
        </div>
    </form>

    <div class="stack">
        <section class="card">
            <div class="card__body text-center">
                <?= Ui::avatar(trim($user['first_name'] . ' ' . $user['last_name']), 'xl', 'solid') ?>
                <h2 style="font-size:1.05rem;margin-top:.7rem">
                    <?= Ui::e(trim($user['first_name'] . ' ' . $user['last_name'])) ?>
                </h2>
                <p class="small subtle mb-2"><?= Ui::e($user['job_title'] ?? $user['role_name']) ?></p>
                <?= Ui::badge((string) $user['role_name'], 'navy', 'shield') ?>
                <?php if (!empty($user['is_demo'])): ?>
                    <div class="mt-2"><?= Ui::badge('Demonstration account', 'gold') ?></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2>Your footprint</h2></div>
            <div class="card__body">
                <div class="facts">
                    <div class="fact">
                        <span class="fact__label">Appointments approved</span>
                        <span class="fact__value"><?= (int) $statistics['approved'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Appointments created</span>
                        <span class="fact__value"><?= (int) $statistics['created'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Notes written</span>
                        <span class="fact__value"><?= (int) $statistics['notes'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Visitors checked in</span>
                        <span class="fact__value"><?= (int) $statistics['checkins'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Open follow-ups</span>
                        <span class="fact__value"><?= (int) $statistics['followups'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Logged actions</span>
                        <span class="fact__value"><?= number_format((int) $statistics['actions']) ?></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card__head">
                <h2>Recent sign-ins</h2>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/profile/security')) ?>">
                    <span>All</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>
            <div class="card__body card__body--tight">
                <?php if ($activity === []): ?>
                    <p class="small muted mb-0" style="padding:.4rem">No sign-in activity recorded yet.</p>
                <?php else: ?>
                    <?php foreach ($activity as $entry): ?>
                        <div class="row row--between small" style="padding:.3rem .4rem">
                            <span>
                                <?= (int) $entry['successful'] === 1
                                    ? Ui::status('confirmed', 'Signed in')
                                    : Ui::status('declined', 'Failed') ?>
                                <span class="cell-sub"><?= Ui::e($entry['ip_address']) ?></span>
                            </span>
                            <span class="tiny muted nowrap"><?= Ui::e(Dates::relative((string) $entry['created_at'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
