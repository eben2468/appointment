<?php
/**
 * @var array $template
 * @var array $variables
 * @var array $recent
 * @var array $errors
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$id      = (int) $template['id'];
$isEmail = (string) $template['channel'] === 'email';
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Templates', 'href' => '/admin/templates'],
            ['label' => (string) $template['name']],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($template['name']) ?></h1>
            <?= Ui::badge(strtoupper((string) $template['channel']), 'navy') ?>
        </div>

        <p class="page-head__meta"><?= Ui::e($template['description'] ?? '') ?></p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" target="_blank" rel="noopener"
           href="<?= Ui::e(Url::to('/admin/templates/' . $id . '/preview')) ?>">
            <?= Ui::icon('eye') ?><span>Preview with sample data</span>
        </a>
    </div>
</div>

<form method="post" action="<?= Ui::e(Url::to('/admin/templates/' . $id)) ?>" data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>The message</h2></div>

                <div class="card__body">
                    <?= Ui::field('name', 'Template name', 'text', [
                        'required' => true, 'value' => (string) $template['name'], 'errors' => $errors,
                        'hint' => 'For your own reference. Not shown to recipients.',
                    ]) ?>

                    <?php if ($isEmail): ?>
                        <?= Ui::field('subject', 'Subject line', 'text', [
                            'required'  => true,
                            'value'     => (string) ($template['subject'] ?? ''),
                            'errors'    => $errors,
                            'maxlength' => 250,
                            'hint'      => 'Placeholders work here too.',
                        ]) ?>

                        <div class="field<?= isset($errors['body_html']) ? ' is-invalid' : '' ?>">
                            <label class="field__label" for="body_html">Message body <span class="req">*</span></label>
                            <p class="field__hint">
                                Simple HTML. Use <code class="mono">&lt;p&gt;</code> for paragraphs,
                                <code class="mono">&lt;table class="detail"&gt;</code> for the details block,
                                <code class="mono">&lt;div class="note"&gt;</code> for a highlighted note and
                                <code class="mono">&lt;a class="button"&gt;</code> for the action button.
                                The masthead, footer and styling are added when the message is sent.
                            </p>
                            <textarea class="textarea mono" id="body_html" name="body_html" rows="18"
                                      style="font-size:.82rem" required><?= Ui::e($template['body_html'] ?? '') ?></textarea>
                            <?php if (isset($errors['body_html'])): ?>
                                <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['body_html']) ?></span></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="field<?= isset($errors['body_text']) ? ' is-invalid' : '' ?>">
                        <label class="field__label" for="body_text">
                            <?= $isEmail ? 'Plain-text version' : 'Message' ?> <span class="req">*</span>
                        </label>
                        <p class="field__hint">
                            <?= $isEmail
                                ? 'Sent alongside the HTML for mail programs that cannot show it. Keep it short and plain.'
                                : 'Keep under 160 characters where you can — longer messages are billed as several parts.' ?>
                        </p>
                        <textarea class="textarea mono" id="body_text" name="body_text"
                                  rows="<?= $isEmail ? 8 : 6 ?>" style="font-size:.82rem"
                                  required <?= $isEmail ? '' : 'maxlength="1000" data-counter' ?>><?= Ui::e($template['body_text'] ?? '') ?></textarea>
                        <?php if (isset($errors['body_text'])): ?>
                            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['body_text']) ?></span></div>
                        <?php endif; ?>
                    </div>

                    <?= Ui::switchField('is_active', 'This template is in use',
                        (int) $template['is_active'] === 1,
                        'Switching it off stops this message being sent at all.') ?>
                </div>

                <div class="card__foot row row--end">
                    <a class="btn btn--ghost" href="<?= Ui::e(Url::to('/admin/templates')) ?>">Cancel</a>
                    <button type="submit" class="btn btn--primary">
                        <?= Ui::icon('check') ?><span>Save the template</span>
                    </button>
                </div>
            </section>

            <?php if ($recent !== []): ?>
                <section class="card card--flush">
                    <div class="card__head">
                        <div>
                            <h2>Recently sent with this template</h2>
                            <div class="card__head-note">Useful for checking your wording landed as you expected.</div>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="table table--compact table--responsive">
                            <thead><tr><th>When</th><th>To</th><th>Subject</th><th>Outcome</th></tr></thead>
                            <tbody>
                            <?php foreach ($recent as $row): ?>
                                <tr>
                                    <td data-label="When"><?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?></td>
                                    <td data-label="To"><span class="small"><?= Ui::e($row['to_email']) ?></span></td>
                                    <td data-label="Subject"><span class="clamp-2 small"><?= Ui::e($row['subject']) ?></span></td>
                                    <td data-label="Outcome">
                                        <?= Ui::status(match ((string) $row['status']) {
                                            'sent' => 'confirmed', 'logged' => 'completed',
                                            'failed' => 'declined', default => 'pending',
                                        }, ucfirst((string) $row['status'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Placeholders</h2>
                        <div class="card__head-note">Click one to insert it where the cursor is.</div>
                    </div>
                </div>

                <div class="card__body card__body--tight">
                    <?php if ($variables === []): ?>
                        <p class="small muted mb-0" style="padding:.4rem">
                            This template does not declare any placeholders.
                        </p>
                    <?php else: ?>
                        <div class="stack stack--tight">
                            <?php foreach ($variables as $variable): ?>
                                <button type="button" class="row row--top gap-1 small"
                                        style="text-align:left;background:none;border:0;padding:.35rem .4rem;
                                               border-radius:var(--r-sm);width:100%"
                                        data-insert="<?= Ui::e('{{' . $variable['name'] . '}}') ?>">
                                    <span class="flex-1">
                                        <span class="mono" style="color:var(--navy-700)">
                                            {{<?= Ui::e($variable['name']) ?>}}
                                        </span>
                                        <span class="cell-sub"><?= Ui::e($variable['description']) ?></span>
                                    </span>
                                    <?= Ui::icon('plus') ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <?= Ui::notice(
                'A placeholder with no value simply disappears, and a details row that would be left empty is '
                . 'removed with it — so an optional field never leaves a blank line in the message.',
                'info',
                'Empty placeholders'
            ) ?>

            <?= Ui::notice(
                'Everything a visitor supplies is escaped before it is inserted, so nothing typed into a request '
                . 'form can inject markup into an email.',
                'gold',
                'Safety'
            ) ?>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var lastField = document.getElementById('body_html') || document.getElementById('body_text');

    ['body_html', 'body_text', 'f-subject'].forEach(function (id) {
        var field = document.getElementById(id);
        if (field) field.addEventListener('focus', function () { lastField = field; });
    });

    document.querySelectorAll('[data-insert]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!lastField) return;

            var token = button.dataset.insert;
            var start = lastField.selectionStart || 0;
            var end = lastField.selectionEnd || 0;

            lastField.value = lastField.value.slice(0, start) + token + lastField.value.slice(end);
            lastField.focus();
            lastField.selectionStart = lastField.selectionEnd = start + token.length;

            window.EAMS.Toast.success(token + ' inserted.');
        });

        button.addEventListener('mouseenter', function () { button.style.background = 'var(--navy-50)'; });
        button.addEventListener('mouseleave', function () { button.style.background = 'none'; });
    });
});
</script>
