<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Requires 'settings.manage' (super_admin passes automatically; staff only if explicitly granted)
$currentUser = require_permission('settings.manage');

$settingKeys = [
    'direct_commission',
    'upline_commission',
    'half_payment_percent',
    'bank_instructions',
];

// Load current values from DB
$currentSettings = [];
foreach ($settingKeys as $key) {
    $currentSettings[$key] = (string)(get_setting($key, '') ?? '');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $newSettings = [
        'direct_commission'    => trim((string)($_POST['direct_commission'] ?? '')),
        'upline_commission'    => trim((string)($_POST['upline_commission'] ?? '')),
        'half_payment_percent' => trim((string)($_POST['half_payment_percent'] ?? '')),
        'bank_instructions'    => trim((string)($_POST['bank_instructions'] ?? '')),
    ];

    // Validate numeric percentage settings
    if ($newSettings['direct_commission'] === '' || !is_numeric($newSettings['direct_commission']) || (float)$newSettings['direct_commission'] < 0 || (float)$newSettings['direct_commission'] > 100) {
        $errors[] = 'Direct commission percentage must be a number between 0 and 100.';
    }
    if ($newSettings['upline_commission'] === '' || !is_numeric($newSettings['upline_commission']) || (float)$newSettings['upline_commission'] < 0 || (float)$newSettings['upline_commission'] > 100) {
        $errors[] = 'Upline commission percentage must be a number between 0 and 100.';
    }
    if ($newSettings['half_payment_percent'] === '' || !is_numeric($newSettings['half_payment_percent']) || (float)$newSettings['half_payment_percent'] <= 0 || (float)$newSettings['half_payment_percent'] > 100) {
        $errors[] = 'Half payment percentage must be a number greater than 0 and up to 100.';
    }
    if ($newSettings['bank_instructions'] === '') {
        $errors[] = 'Bank deposit instructions cannot be empty.';
    }

    if (empty($errors)) {
        $oldDiff = [];
        $newDiff = [];

        foreach ($settingKeys as $key) {
            if ($currentSettings[$key] !== $newSettings[$key]) {
                $oldDiff[$key] = $currentSettings[$key];
                $newDiff[$key] = $newSettings[$key];
                set_setting($key, $newSettings[$key]);
            }
        }

        if (!empty($newDiff)) {
            audit_log('settings_updated', 'settings', null, [
                'old' => $oldDiff,
                'new' => $newDiff,
            ]);
            set_flash('success', 'Platform settings have been updated and logged.');
        } else {
            set_flash('info', 'No changes were detected in platform settings.');
        }

        redirect('/admin/settings.php');
    } else {
        // Keep submitted values in form on validation error
        $currentSettings = $newSettings;
    }
}

$pageTitle  = 'Platform Settings';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Platform Settings</h3>
    <p class="text-muted small mb-0">Configure commission rates, installment thresholds, and payment instructions.</p>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= e_($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">Commission &amp; Payment Rules</h5>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="direct_commission" class="form-label fw-semibold">Direct Commission (%)</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" max="100" class="form-control"
                                       id="direct_commission" name="direct_commission"
                                       value="<?= e_($currentSettings['direct_commission']) ?>" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text">Earned by direct referring advisor.</div>
                        </div>

                        <div class="col-md-4">
                            <label for="upline_commission" class="form-label fw-semibold">Upline Commission (%)</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" max="100" class="form-control"
                                       id="upline_commission" name="upline_commission"
                                       value="<?= e_($currentSettings['upline_commission']) ?>" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text">Distributed across eligible upline sponsors.</div>
                        </div>

                        <div class="col-md-4">
                            <label for="half_payment_percent" class="form-label fw-semibold">Half Payment (%)</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="1" max="100" class="form-control"
                                       id="half_payment_percent" name="half_payment_percent"
                                       value="<?= e_($currentSettings['half_payment_percent']) ?>" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text">Minimum initial installment percentage.</div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="bank_instructions" class="form-label fw-semibold">Bank Deposit / Transfer Instructions</label>
                        <textarea class="form-control" id="bank_instructions" name="bank_instructions" rows="6" required><?= e_($currentSettings['bank_instructions']) ?></textarea>
                        <div class="form-text">Shown to students during checkout when paying via bank slip upload.</div>
                    </div>

                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-save me-1"></i> Save Settings
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>