<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'staff.manage' permission
$currentUser = require_permission('staff.manage');
$pdo = db();

$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = $editId > 0;
$staffRecord = null;
$assignedPermissions = [];

// Load existing staff record if editing
if ($isEdit) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id AND role = 'staff' LIMIT 1");
    $stmt->execute([':id' => $editId]);
    $staffRecord = $stmt->fetch();

    if (!$staffRecord) {
        set_flash('danger', 'Staff member not found.');
        redirect('/admin/staff_list.php');
    }

    $permStmt = $pdo->prepare('SELECT permission_code FROM user_permissions WHERE user_id = :uid');
    $permStmt->execute([':uid' => $editId]);
    $assignedPermissions = $permStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

// Fetch all rows from the permissions table
// Supports standard schema columns (code/permission_code, name/label, description, category/module)
$allPermissions = [];
try {
    $permQuery = $pdo->query('SELECT * FROM permissions ORDER BY id ASC');
    $allPermissions = $permQuery->fetchAll();
} catch (PDOException $e) {
    error_log('Error loading permissions table: ' . $e->getMessage());
}

$errors = [];
$formData = [
    'full_name' => $staffRecord['full_name'] ?? '',
    'email'     => $staffRecord['email'] ?? '',
    'phone'     => $staffRecord['phone'] ?? '',
    'status'    => $staffRecord['status'] ?? 'active',
];
$selectedPerms = $assignedPermissions;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['full_name'] = trim((string)($_POST['full_name'] ?? ''));
    $formData['email']     = strtolower(trim((string)($_POST['email'] ?? '')));
    $formData['phone']     = trim((string)($_POST['phone'] ?? ''));
    $formData['status']    = (string)($_POST['status'] ?? 'active');
    $tempPassword          = (string)($_POST['temp_password'] ?? '');
    $postedPerms           = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : [];

    // Build whitelist of valid permission codes from DB
    $validCodes = [];
    foreach ($allPermissions as $pRow) {
        $codeVal = $pRow['code'] ?? ($pRow['permission_code'] ?? '');
        if ($codeVal !== '') {
            $validCodes[] = $codeVal;
        }
    }
    $selectedPerms = array_values(array_unique(array_intersect($postedPerms, $validCodes)));

    // Validation
    if ($formData['full_name'] === '' || mb_strlen($formData['full_name']) < 2) {
        $errors[] = 'Full name is required (minimum 2 characters).';
    }
    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!in_array($formData['status'], ['active', 'suspended'], true)) {
        $errors[] = 'Invalid status selected.';
    }
    if ($isEdit && $editId === (int)$currentUser['id'] && $formData['status'] !== 'active') {
        $errors[] = 'You cannot suspend your own account.';
    }

    // Temporary password is required when creating; optional when editing
    if (!$isEdit && strlen($tempPassword) < 8) {
        $errors[] = 'Temporary password is required and must be at least 8 characters.';
    } elseif ($isEdit && $tempPassword !== '' && strlen($tempPassword) < 8) {
        $errors[] = 'New temporary password must be at least 8 characters if provided.';
    }

    // Check email uniqueness
    if (empty($errors)) {
        $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1');
        $emailCheck->execute([
            ':email' => $formData['email'],
            ':id'    => $editId,
        ]);
        if ($emailCheck->fetch()) {
            $errors[] = 'Another account already uses this email address.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $oldValues = [
                    'full_name'   => $staffRecord['full_name'],
                    'email'       => $staffRecord['email'],
                    'phone'       => $staffRecord['phone'],
                    'status'      => $staffRecord['status'],
                    'permissions' => $assignedPermissions,
                ];

                if ($tempPassword !== '') {
                    $hash = password_hash($tempPassword, PASSWORD_DEFAULT);
                    $upd = $pdo->prepare(
                        "UPDATE users
                         SET full_name = :full_name, email = :email, phone = :phone,
                             status = :status, password_hash = :hash, must_change_pw = 1
                         WHERE id = :id AND role = 'staff'"
                    );
                    $upd->execute([
                        ':full_name' => $formData['full_name'],
                        ':email'     => $formData['email'],
                        ':phone'     => $formData['phone'] !== '' ? $formData['phone'] : null,
                        ':status'    => $formData['status'],
                        ':hash'      => $hash,
                        ':id'        => $editId,
                    ]);
                } else {
                    $upd = $pdo->prepare(
                        "UPDATE users
                         SET full_name = :full_name, email = :email, phone = :phone, status = :status
                         WHERE id = :id AND role = 'staff'"
                    );
                    $upd->execute([
                        ':full_name' => $formData['full_name'],
                        ':email'     => $formData['email'],
                        ':phone'     => $formData['phone'] !== '' ? $formData['phone'] : null,
                        ':status'    => $formData['status'],
                        ':id'        => $editId,
                    ]);
                }

                // Replace user_permissions rows
                $delPerm = $pdo->prepare('DELETE FROM user_permissions WHERE user_id = :uid');
                $delPerm->execute([':uid' => $editId]);

                if (!empty($selectedPerms)) {
                    $insPerm = $pdo->prepare('INSERT INTO user_permissions (user_id, permission_code) VALUES (:uid, :code)');
                    foreach ($selectedPerms as $permCode) {
                        $insPerm->execute([
                            ':uid'  => $editId,
                            ':code' => $permCode,
                        ]);
                    }
                }

                $newValues = [
                    'full_name'      => $formData['full_name'],
                    'email'          => $formData['email'],
                    'phone'          => $formData['phone'],
                    'status'         => $formData['status'],
                    'password_reset' => $tempPassword !== '',
                    'permissions'    => $selectedPerms,
                ];

                audit_log('staff_updated', 'users', $editId, [
                    'old' => $oldValues,
                    'new' => $newValues,
                ]);

                $pdo->commit();
                set_flash('success', 'Staff member and permissions updated successfully.');
                redirect('/admin/staff_list.php');
            } else {
                // Create new staff member with must_change_pw = 1
                $hash = password_hash($tempPassword, PASSWORD_DEFAULT);
                $refCode = 'STF' . strtoupper(bin2hex(random_bytes(3)));

                $ins = $pdo->prepare(
                    "INSERT INTO users (
                        full_name, email, phone, password_hash, role, is_advisor,
                        referral_code, sponsor_id, path, status, must_change_pw, created_at
                     ) VALUES (
                        :full_name, :email, :phone, :hash, 'staff', 0,
                        :ref_code, NULL, '/', :status, 1, NOW()
                     )"
                );
                $ins->execute([
                    ':full_name' => $formData['full_name'],
                    ':email'     => $formData['email'],
                    ':phone'     => $formData['phone'] !== '' ? $formData['phone'] : null,
                    ':hash'      => $hash,
                    ':ref_code'  => $refCode,
                    ':status'    => $formData['status'],
                ]);

                $newStaffId = (int)$pdo->lastInsertId();

                // Set materialized path
                $pathUpd = $pdo->prepare('UPDATE users SET path = :path WHERE id = :id');
                $pathUpd->execute([
                    ':path' => '/' . $newStaffId . '/',
                    ':id'   => $newStaffId,
                ]);

                // Insert assigned permissions
                if (!empty($selectedPerms)) {
                    $insPerm = $pdo->prepare('INSERT INTO user_permissions (user_id, permission_code) VALUES (:uid, :code)');
                    foreach ($selectedPerms as $permCode) {
                        $insPerm->execute([
                            ':uid'  => $newStaffId,
                            ':code' => $permCode,
                        ]);
                    }
                }

                audit_log('staff_created', 'users', $newStaffId, [
                    'old' => null,
                    'new' => [
                        'full_name'   => $formData['full_name'],
                        'email'       => $formData['email'],
                        'phone'       => $formData['phone'],
                        'status'      => $formData['status'],
                        'permissions' => $selectedPerms,
                    ],
                ]);

                $pdo->commit();
                set_flash('success', 'Staff member created. They will be prompted to change their temporary password upon first login.');
                redirect('/admin/staff_list.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to save staff member: ' . $e->getMessage();
        }
    }
}

$pageTitle  = $isEdit ? 'Edit Staff Member' : 'Create Staff Member';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1"><?= $isEdit ? 'Edit Staff Member' : 'Add New Staff Member' ?></h3>
        <p class="text-muted small mb-0">Configure account details and assign granular module permissions.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/staff_list.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Staff List
    </a>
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

<form method="POST" action="" novalidate>
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- Left Column: Account Details -->
        <div class="col-lg-5">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Account Details</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full Name *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e_($formData['full_name']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address *</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e_($formData['email']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?= e_($formData['phone']) ?>">
                    </div>

                    <div class="mb-3">
                        <label for="temp_password" class="form-label">
                            <?= $isEdit ? 'Reset Temporary Password (Optional)' : 'Temporary Password *' ?>
                        </label>
                        <input type="password" class="form-control" id="temp_password" name="temp_password" <?= $isEdit ? '' : 'required' ?>>
                        <div class="form-text">
                            <?= $isEdit
                                ? 'Leave blank to keep current password. Entering a new one forces a password change on next login.'
                                : 'Minimum 8 characters. User will be forced to change this on first login.' ?>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="status" class="form-label">Account Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="active" <?= $formData['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="suspended" <?= $formData['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Permissions Matrix -->
        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">Assigned Permissions</h5>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="selectAllPerms">Select All</button>
                        <button type="button" class="btn btn-outline-secondary" id="clearAllPerms">Clear All</button>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($allPermissions)): ?>
                        <div class="alert alert-warning mb-0">
                            No permission rows found in the <code>permissions</code> table.
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($allPermissions as $perm): ?>
                                <?php
                                $pCode  = (string)($perm['code'] ?? ($perm['permission_code'] ?? ''));
                                $pLabel = (string)($perm['name'] ?? ($perm['label'] ?? $pCode));
                                $pDesc  = (string)($perm['description'] ?? '');
                                $checked = in_array($pCode, $selectedPerms, true);
                                $inputId = 'perm_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $pCode);
                                ?>
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100 <?= $checked ? 'border-primary bg-light' : '' ?>">
                                        <div class="form-check">
                                            <input class="form-check-input perm-checkbox" type="checkbox"
                                                   name="permissions[]"
                                                   value="<?= e_($pCode) ?>"
                                                   id="<?= e_($inputId) ?>"
                                                   <?= $checked ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-semibold d-block" for="<?= e_($inputId) ?>">
                                                <?= e_($pLabel) ?>
                                                <span class="d-block small text-primary font-monospace"><?= e_($pCode) ?></span>
                                            </label>
                                            <?php if ($pDesc !== ''): ?>
                                                <small class="text-muted d-block mt-1"><?= e_($pDesc) ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-white py-3 text-end">
                    <a href="<?= e_(BASE_URL) ?>/admin/staff_list.php" class="btn btn-outline-secondary me-2">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Save Changes' : 'Create Staff Account' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkboxes = document.querySelectorAll('.perm-checkbox');
    document.getElementById('selectAllPerms')?.addEventListener('click', () => {
        checkboxes.forEach(cb => cb.checked = true);
    });
    document.getElementById('clearAllPerms')?.addEventListener('click', () => {
        checkboxes.forEach(cb => cb.checked = false);
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>