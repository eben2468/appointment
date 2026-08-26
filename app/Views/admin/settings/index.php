<?php
/**
 * @var string      $group
 * @var array       $groups
 * @var array       $settings
 * @var array       $meta
 * @var string|null $logoUrl
 * @var string|null $loginImageUrl
 * @var int         $loginOverlay
 * @var array       $demo
 * @var array       $mail
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

/** Render one setting row from its database definition. */
$renderSetting = static function (array $setting) use ($errors): string {
    $key   = (string) $setting['key'];
    $type  = (string) $setting['type'];
    $value = (string) ($setting['value'] ?? '');
    $name  = 'settings[' . $key . ']';
    $id    = 'set-' . str_replace('_', '-', $key);

    $label = Ui::e((string) $setting['label']);
    $hint  = $setting['description'] !== null
        ? '<p class="field__hint">' . Ui::e((string) $setting['description']) . '</p>'
        : '';

    if ($type === 'bool') {
        $checked = in_array($value, ['1', 'true', 'yes', 'on'], true);

        return '<div class="field">'
            . '<label class="switch" for="' . $id . '">'
            . '<input type="checkbox" id="' . $id . '" name="' . $name . '" value="1"' . ($checked ? ' checked' : '') . '>'
            . '<span class="switch__track"></span>'
            . '<span class="switch__label">' . $label . '</span>'
            . '</label>'
            . ($setting['description'] !== null
                ? '<p class="field__hint" style="margin-top:.3rem;margin-left:3.1rem">'
                  . Ui::e((string) $setting['description']) . '</p>'
                : '')
            . '</div>';
    }

    if ($type === 'select') {
        $options = [];

        foreach (explode(';', (string) ($setting['options'] ?? '')) as $option) {
            if ($option === '') {
                continue;
            }

            // "value|Label" or just "value"
            $parts               = explode('|', $option, 2);
            $options[$parts[0]]  = $parts[1] ?? $parts[0];
        }

        $html = '<div class="field"><label class="field__label" for="' . $id . '">' . $label . '</label>' . $hint
            . '<select class="select" id="' . $id . '" name="' . $name . '">';

        foreach ($options as $optionValue => $optionLabel) {
            $html .= '<option value="' . Ui::e($optionValue) . '"'
                . ((string) $optionValue === $value ? ' selected' : '') . '>'
                . Ui::e($optionLabel) . '</option>';
        }

        return $html . '</select></div>';
    }

    if ($type === 'text') {
        return '<div class="field"><label class="field__label" for="' . $id . '">' . $label . '</label>' . $hint
            . '<textarea class="textarea" id="' . $id . '" name="' . $name . '" rows="3">'
            . Ui::e($value) . '</textarea></div>';
    }

    $inputType = $type === 'int' ? 'number' : ($type === 'time' ? 'time' : 'text');

    return '<div class="field"><label class="field__label" for="' . $id . '">' . $label . '</label>' . $hint
        . '<input class="input" type="' . $inputType . '" id="' . $id . '" name="' . $name . '" '
        . 'value="' . Ui::e($value) . '"' . ($type === 'int' ? ' min="0"' : '') . '></div>';
};
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Settings'],
        ]) ?>
        <h1>Settings</h1>
        <p class="page-head__meta"><?= Ui::e($meta[1]) ?></p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/diagnostics')) ?>">
            <?= Ui::icon('activity') ?><span>Diagnostics</span>
        </a>
    </div>
</div>

<?= Ui::tabs(array_map(
    static fn (string $slug): array => [
        'label'  => $groups[$slug][0],
        'href'   => '/admin/settings/' . $slug,
        'icon'   => $groups[$slug][2],
        'active' => $slug === $group,
    ],
    array_keys($groups)
)) ?>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <form class="card" method="post" action="<?= Ui::e(Url::to('/admin/settings/save')) ?>" data-loading data-guard>
            <?= Csrf::field() ?>
            <input type="hidden" name="group" value="<?= Ui::e($group) ?>">

            <div class="card__head">
                <div>
                    <h2><?= Ui::e($meta[0]) ?></h2>
                    <div class="card__head-note"><?= count($settings) ?> setting(s) in this group.</div>
                </div>
            </div>

            <div class="card__body">
                <?php foreach ($settings as $setting): ?>
                    <?= $renderSetting($setting) ?>
                <?php endforeach; ?>
            </div>

            <div class="card__foot row row--end">
                <button type="submit" class="btn btn--primary">
                    <?= Ui::icon('check') ?><span>Save these settings</span>
                </button>
            </div>
        </form>

        <?php if ($group === 'general'): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>University logo</h2>
                        <div class="card__head-note">
                            Appears in the sidebar, on the public portal, in emails and on printed sheets.
                        </div>
                    </div>
                </div>

                <div class="card__body">
                    <div class="branding-row">
                        <div style="flex:0 0 auto;width:110px;height:110px;display:grid;place-items:center;
                                    background:var(--surface-3);border:1px solid var(--line);border-radius:var(--r)">
                            <?php if ($logoUrl !== null): ?>
                                <img src="<?= Ui::e($logoUrl) ?>" alt="Current logo"
                                     style="max-width:92px;max-height:92px;object-fit:contain">
                            <?php else: ?>
                                <span class="brandmark" style="width:56px;height:56px;font-size:1.1rem">VVU</span>
                            <?php endif; ?>
                        </div>

                        <form method="post" action="<?= Ui::e(Url::to('/admin/settings/logo')) ?>"
                              enctype="multipart/form-data" class="flex-1" data-loading>
                            <?= Csrf::field() ?>

                            <?php if ($logoUrl === null): ?>
                                <p class="small subtle mb-2">
                                    No logo has been uploaded, so a lettermark placeholder is shown. This is
                                    deliberate — the University's own mark should be supplied by the office rather
                                    than invented.
                                </p>
                            <?php endif; ?>

                            <label class="filedrop" data-filedrop>
                                <input type="file" name="logo" accept=".png,.jpg,.jpeg,.svg,.webp" required>
                                <?= Ui::icon('upload', 'icon icon-lg') ?>
                                <span class="filedrop__title">Choose an image</span>
                                <span class="filedrop__hint">PNG, JPG, SVG or WebP, up to 2 MB. A square mark works best.</span>
                            </label>
                            <div class="file-list" data-filelist></div>

                            <button type="submit" class="btn btn--primary mt-2">
                                <?= Ui::icon('upload') ?><span>Upload the logo</span>
                            </button>
                        </form>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Sign-in image</h2>
                        <div class="card__head-note">
                            A photograph shown behind the panel on the sign-in page — the campus, the
                            administration block, a graduation.
                        </div>
                    </div>
                    <?php if ($loginImageUrl !== null): ?>
                        <?= Ui::badge('In use', 'ok') ?>
                    <?php endif; ?>
                </div>

                <div class="card__body">
                    <div class="branding-row">
                        <div class="login-image-preview<?= $loginImageUrl === null ? ' is-empty' : '' ?>"
                             <?php if ($loginImageUrl !== null): ?>
                                 style="background-image:url('<?= Ui::e($loginImageUrl) ?>')"
                             <?php endif; ?>>
                            <?php if ($loginImageUrl !== null): ?>
                                <span class="login-image-preview__scrim"
                                      style="opacity:<?= Ui::e((string) round($loginOverlay / 100, 3)) ?>"></span>
                                <span class="login-image-preview__label">Sign-in panel</span>
                            <?php else: ?>
                                <?= Ui::icon('image', 'icon icon-lg') ?>
                                <span>No image</span>
                            <?php endif; ?>
                        </div>

                        <div class="flex-1">
                            <form method="post" action="<?= Ui::e(Url::to('/admin/settings/login-image')) ?>"
                                  enctype="multipart/form-data" data-loading>
                                <?= Csrf::field() ?>

                                <label class="filedrop" data-filedrop>
                                    <input type="file" name="login_image" accept=".png,.jpg,.jpeg,.webp" required>
                                    <?= Ui::icon('upload', 'icon icon-lg') ?>
                                    <span class="filedrop__title">Choose a photograph</span>
                                    <span class="filedrop__hint">
                                        JPG, PNG or WebP, up to 6 MB. A tall, landscape photograph works best —
                                        it is cropped to fill the left-hand panel.
                                    </span>
                                </label>
                                <div class="file-list" data-filelist></div>

                                <button type="submit" class="btn btn--primary mt-2">
                                    <?= Ui::icon('upload') ?><span>Upload the image</span>
                                </button>
                            </form>

                            <?php if ($loginImageUrl !== null): ?>
                                <div class="row gap-2 mt-3" style="align-items:flex-end">
                                    <form method="post"
                                          action="<?= Ui::e(Url::to('/admin/settings/login-image/overlay')) ?>"
                                          class="row gap-2" style="align-items:flex-end">
                                        <?= Csrf::field() ?>
                                        <div class="field mb-0" style="min-width:210px">
                                            <label class="field__label" for="login-overlay">Colour over the photograph</label>
                                            <p class="field__hint">
                                                Higher values darken the picture so the wording reads clearly.
                                            </p>
                                            <select class="select" id="login-overlay" name="login_image_overlay">
                                                <?php foreach ([30 => 'Light (30%)', 45 => 'Soft (45%)', 62 => 'Balanced (62%)',
                                                                78 => 'Strong (78%)', 90 => 'Very strong (90%)'] as $level => $label): ?>
                                                    <option value="<?= (int) $level ?>"
                                                        <?= $loginOverlay === $level ? 'selected' : '' ?>><?= Ui::e($label) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn--secondary">
                                            <?= Ui::icon('check') ?><span>Apply</span>
                                        </button>
                                    </form>

                                    <form method="post"
                                          action="<?= Ui::e(Url::to('/admin/settings/login-image/remove')) ?>"
                                          onsubmit="return confirm('Remove the sign-in image? The drawn artwork returns in its place.')">
                                        <?= Csrf::field() ?>
                                        <button type="submit" class="btn btn--danger-quiet">
                                            <?= Ui::icon('trash') ?><span>Remove image</span>
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Homepage photographs</h2>
                        <div class="card__head-note">
                            The three pictures the public homepage carries. Each is optional — where none is
                            uploaded the page falls back to its own artwork.
                        </div>
                    </div>
                    <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/appointment')) ?>"
                       target="_blank" rel="noopener">
                        <?= Ui::icon('arrow-up-right') ?><span>View the homepage</span>
                    </a>
                </div>

                <div class="card__body">
                    <div class="portal-images">
                        <?php
                        $slotHints = [
                            'hero'  => 'The wide banner at the top. A landscape photograph of the campus or the '
                                     . 'administration block works best — it is cropped to a broad panel.',
                            'about' => 'Sits beside the description of what the office handles. Portrait or square '
                                     . 'suits this one — an interior, the Council chamber, a meeting.',
                            'cta'   => 'Behind the closing invitation at the foot of the page. It sits under a '
                                     . 'strong colour wash, so almost any photograph reads well.',
                        ];

                        foreach ($portalSlots as $slot => $meta):
                            $url = $portalImages[$slot] ?? null;
                        ?>
                            <div class="portal-image">
                                <div class="portal-image__preview<?= $url === null ? ' is-empty' : '' ?>"
                                     <?php if ($url !== null): ?>style="background-image:url('<?= Ui::e($url) ?>')"<?php endif; ?>>
                                    <?php if ($url === null): ?>
                                        <?= Ui::icon('image', 'icon icon-lg') ?><span>No image</span>
                                    <?php endif; ?>
                                </div>

                                <div class="portal-image__body">
                                    <div class="row row--between" style="align-items:flex-start">
                                        <strong><?= Ui::e($meta[2]) ?></strong>
                                        <?php if ($url !== null): ?><?= Ui::badge('In use', 'ok') ?><?php endif; ?>
                                    </div>

                                    <p class="tiny subtle mt-1 mb-2"><?= Ui::e($slotHints[$slot] ?? '') ?></p>

                                    <form method="post"
                                          action="<?= Ui::e(Url::to('/admin/settings/portal-image/' . $slot)) ?>"
                                          enctype="multipart/form-data" data-loading>
                                        <?= Csrf::field() ?>

                                        <label class="filedrop filedrop--sm" data-filedrop>
                                            <input type="file" name="portal_image" accept=".png,.jpg,.jpeg,.webp" required>
                                            <?= Ui::icon('upload') ?>
                                            <span class="filedrop__title">Choose a photograph</span>
                                            <span class="filedrop__hint">JPG, PNG or WebP, up to 6 MB.</span>
                                        </label>
                                        <div class="file-list" data-filelist></div>

                                        <div class="row gap-2 mt-2">
                                            <button type="submit" class="btn btn--primary btn--sm">
                                                <?= Ui::icon('upload') ?><span>Upload</span>
                                            </button>

                                            <?php if ($url !== null): ?>
                                                <button type="submit" class="btn btn--danger-quiet btn--sm"
                                                        formaction="<?= Ui::e(Url::to('/admin/settings/portal-image/' . $slot . '/remove')) ?>"
                                                        formnovalidate
                                                        onclick="return confirm('Remove this photograph from the homepage?')">
                                                    <?= Ui::icon('trash') ?><span>Remove</span>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if (($portalImages['hero'] ?? null) !== null): ?>
                        <form method="post" action="<?= Ui::e(Url::to('/admin/settings/portal-overlay')) ?>"
                              class="row gap-2 mt-3" style="align-items:flex-end">
                            <?= Csrf::field() ?>
                            <div class="field mb-0" style="min-width:230px">
                                <label class="field__label" for="portal-overlay">Colour over the banner</label>
                                <p class="field__hint">Higher values darken the picture so the wording reads clearly.</p>
                                <select class="select" id="portal-overlay" name="portal_hero_overlay">
                                    <?php foreach ([30 => 'Light (30%)', 45 => 'Soft (45%)', 58 => 'Balanced (58%)',
                                                    72 => 'Strong (72%)', 88 => 'Very strong (88%)'] as $level => $label): ?>
                                        <option value="<?= (int) $level ?>"
                                            <?= $portalOverlay === $level ? 'selected' : '' ?>><?= Ui::e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn--secondary">
                                <?= Ui::icon('check') ?><span>Apply</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($demo['users'] > 0 || $demo['appointments'] > 0): ?>
                <section class="card">
                    <div class="card__head">
                        <div>
                            <h2>Demonstration data</h2>
                            <div class="card__head-note">
                                <?= (int) $demo['users'] ?> account(s), <?= (int) $demo['visitors'] ?> visitor(s)
                                and <?= (int) $demo['appointments'] ?> appointment(s) are marked as demonstration data.
                            </div>
                        </div>
                        <?= Ui::badge('Not real data', 'gold') ?>
                    </div>

                    <div class="card__body">
                        <?= Ui::notice(
                            'Demonstration accounts share a published password and are listed on the sign-in page. '
                            . 'Remove this data before the system carries real business.',
                            'warn'
                        ) ?>

                        <form method="post" action="<?= Ui::e(Url::to('/admin/settings/demo-purge')) ?>" class="mt-3"
                              onsubmit="return confirm('Permanently remove all demonstration data? This cannot be undone.')">
                            <?= Csrf::field() ?>

                            <label class="check mb-2">
                                <input type="checkbox" name="confirm" value="1" required>
                                <span class="check__text">
                                    <span class="check__title">I understand this cannot be undone</span>
                                    <span class="check__hint">
                                        Demonstration appointments, visitors, follow-ups, recurring meetings, blocked
                                        periods and accounts are deleted. Your own administrator account and all
                                        reference data are untouched.
                                    </span>
                                </span>
                            </label>

                            <button type="submit" class="btn btn--danger-quiet">
                                <?= Ui::icon('trash') ?><span>Remove all demonstration data</span>
                            </button>
                        </form>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($group === 'notifications'): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Test the mail configuration</h2>
                        <div class="card__head-note">Sends a real message through the current driver.</div>
                    </div>
                    <?= Ui::badge('Driver: ' . $mail['driver'], $mail['driver'] === 'smtp' ? 'ok' : 'warn') ?>
                </div>

                <div class="card__body">
                    <?php if ($mail['driver'] === 'log'): ?>
                        <?= Ui::notice(
                            'The driver is <code class="mono">log</code>, so nothing is actually delivered — messages '
                            . 'are written to the delivery log and to <code class="mono">storage/logs/mail</code>. '
                            . 'To send for real, set <code class="mono">MAIL_DRIVER=smtp</code> in the .env file along '
                            . 'with your host, port, username and password.',
                            'warn',
                            'Email is not being sent',
                            true
                        ) ?>
                    <?php else: ?>
                        <dl class="detail-list detail-list--compact mb-3">
                            <dt>Host</dt><dd class="mono"><?= Ui::e($mail['host']) ?>:<?= (int) $mail['port'] ?></dd>
                            <dt>From</dt><dd class="mono"><?= Ui::e($mail['from']) ?></dd>
                        </dl>
                    <?php endif; ?>

                    <form method="post" action="<?= Ui::e(Url::to('/admin/settings/mail-test')) ?>" data-loading>
                        <?= Csrf::field() ?>
                        <div class="row" style="gap:.5rem;align-items:flex-end">
                            <div class="flex-1">
                                <?= Ui::field('test_email', 'Send a test message to', 'email', [
                                    'required' => true,
                                    'value'    => (string) (\App\Core\Auth::user()['email'] ?? ''),
                                ]) ?>
                            </div>
                            <button type="submit" class="btn btn--secondary" style="margin-bottom:1.05rem">
                                <?= Ui::icon('send') ?><span>Send</span>
                            </button>
                        </div>
                    </form>

                    <div class="divider divider--soft"></div>

                    <p class="eyebrow mb-2">Other channels</p>
                    <dl class="detail-list detail-list--compact">
                        <dt>SMS driver</dt>
                        <dd>
                            <?= Ui::e($mail['sms']) ?>
                            <?php if ($mail['sms'] === 'log'): ?>
                                <span class="cell-sub">Set SMS_DRIVER=http with your gateway details to go live.</span>
                            <?php endif; ?>
                        </dd>
                        <dt>WhatsApp driver</dt>
                        <dd>
                            <?= Ui::e($mail['whatsapp']) ?>
                            <?php if ($mail['whatsapp'] === 'log'): ?>
                                <span class="cell-sub">Set WHATSAPP_DRIVER=cloud_api with your credentials to go live.</span>
                            <?php endif; ?>
                        </dd>
                    </dl>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>Where settings live</h2></div>
            <div class="card__body">
                <p class="small subtle">
                    Everything on this page is stored in the database and can be changed at any time.
                </p>
                <p class="small subtle mb-0">
                    Credentials — database, SMTP, SMS and WhatsApp keys — are deliberately <em>not</em> here. They
                    live in the <code class="mono">.env</code> file outside the web root, so they are never exposed
                    through the interface and never end up in a database backup.
                </p>
            </div>
        </section>

        <?php if ($group === 'appointment'): ?>
            <?= Ui::notice(
                'These rules govern the public portal immediately. Appointments already booked keep their times '
                . 'even if they would no longer be allowed.',
                'info',
                'Effect on existing bookings'
            ) ?>

            <section class="card">
                <div class="card__body">
                    <p class="eyebrow mb-2">See the effect</p>
                    <a class="btn btn--secondary btn--block" href="<?= Ui::e(Url::to('/availability')) ?>">
                        <?= Ui::icon('calendar-clock') ?><span>Availability, with a fortnight preview</span>
                    </a>
                    <a class="btn btn--ghost btn--block mt-2" target="_blank" rel="noopener"
                       href="<?= Ui::e(Url::to('/appointment/request')) ?>">
                        <?= Ui::icon('external') ?><span>The public request form</span>
                    </a>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($group === 'security'): ?>
            <?= Ui::notice(
                'Session timeout and lock-out apply from the next sign-in. Reducing the timeout does not sign out '
                . 'anybody who is already working.',
                'info',
                'When these take effect'
            ) ?>

            <section class="card">
                <div class="card__body">
                    <p class="eyebrow mb-2">Also worth checking</p>
                    <a class="btn btn--secondary btn--block" href="<?= Ui::e(Url::to('/admin/sign-in-activity', ['failures' => 1])) ?>">
                        <?= Ui::icon('shield') ?><span>Failed sign-in attempts</span>
                    </a>
                    <a class="btn btn--ghost btn--block mt-2" href="<?= Ui::e(Url::to('/admin/audit')) ?>">
                        <?= Ui::icon('history') ?><span>The activity log</span>
                    </a>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
