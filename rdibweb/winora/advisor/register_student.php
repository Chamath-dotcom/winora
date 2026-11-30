<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/srn_helper.php';

// Only logged-in advisors (is_advisor = 1) can access
$advisor = require_advisor();
$pdo = db();

// Fetch active courses including `course_type` ('main' vs 'additional')
$coursesStmt = $pdo->query(
    'SELECT `id`, `title`, `fee`, `delivery`, `course_type`, `duration_text`
     FROM `courses`
     WHERE `is_active` = 1
     ORDER BY `course_type` ASC, `title` ASC'
);
$activeCourses = $coursesStmt->fetchAll();

// Map courses by ID for quick lookup and group by course_type
$coursesMap        = [];
$mainCourses       = [];
$additionalCourses = [];

foreach ($activeCourses as $c) {
    $coursesMap[(int)$c['id']] = $c;
    if (($c['course_type'] ?? 'main') === 'additional') {
        $additionalCourses[] = $c;
    } else {
        $mainCourses[] = $c;
    }
}

$halfPaymentPercent = (float)(get_setting('half_payment_percent', 50) ?? 50);

$errors = [];
$formData = [
    'full_name'     => '',
    'email'         => '',
    'phone'         => '',
    'nic'           => '',
    'address'       => '',
    'course_id'     => isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0,
    'delivery_mode' => 'online',
    'payment_plan'  => 'full',
];

// Retrieve one-time registration success credentials from session
$createdStudentInfo = $_SESSION['new_student_credentials'] ?? null;
unset($_SESSION['new_student_credentials']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['full_name']     = trim((string)($_POST['full_name'] ?? ''));
    $formData['email']         = strtolower(trim((string)($_POST['email'] ?? '')));
    $formData['phone']         = trim((string)($_POST['phone'] ?? ''));
    $formData['nic']           = strtoupper(trim((string)($_POST['nic'] ?? '')));
    $formData['address']       = trim((string)($_POST['address'] ?? ''));
    $formData['course_id']     = (int)($_POST['course_id'] ?? 0);
    $formData['delivery_mode'] = (string)($_POST['delivery_mode'] ?? '');
    $formData['payment_plan']  = (string)($_POST['payment_plan'] ?? '');

    if ($formData['full_name'] === '' || mb_strlen($formData['full_name']) < 2) {
        $errors[] = 'Student full name is required (minimum 2 characters).';
    }
    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address for the student.';
    }
    if ($formData['phone'] === '' || mb_strlen($formData['phone']) < 7) {
        $errors[] = 'A valid phone number is required.';
    }
    if ($formData['nic'] === '' || !preg_match('/^(?:[0-9]{9}[VX]|[0-9]{12})$/', $formData['nic'])) {
        $errors[] = 'Please enter a valid Sri Lankan NIC number (9 digits + V/X or 12 digits).';
    }
    if ($formData['address'] === '') {
        $errors[] = 'Residential address is required.';
    }
    if (!isset($coursesMap[$formData['course_id']])) {
        $errors[] = 'Please select a valid active course.';
    }
    if (!in_array($formData['delivery_mode'], ['physical', 'online'], true)) {
        $errors[] = 'Please select a valid delivery mode (Physical or Online).';
    }
    if (!in_array($formData['payment_plan'], ['full', 'half'], true)) {
        $errors[] = 'Please select a valid payment plan (Full or Half).';
    }

    // Verify selected delivery mode is supported by courses.delivery
    if (isset($coursesMap[$formData['course_id']]) && in_array($formData['delivery_mode'], ['physical', 'online'], true)) {
        $courseMode = (string)$coursesMap[$formData['course_id']]['delivery'];
        if ($courseMode !== 'both' && $courseMode !== $formData['delivery_mode']) {
            $errors[] = 'The selected course only supports "' . ucfirst($courseMode) . '" delivery mode.';
        }
    }

    // Check duplicate email
    if (empty($errors)) {
        $dupCheck = $pdo->prepare('SELECT `id` FROM `users` WHERE `email` = :email LIMIT 1');
        $dupCheck->execute([':email' => $formData['email']]);
        if ($dupCheck->fetch()) {
            $errors[] = 'This email address is already registered in Winora. Each student must have a unique email address.';
        }
    }

    if (empty($errors)) {
        $selectedCourse = $coursesMap[$formData['course_id']];
        $courseFee      = (float)$selectedCourse['fee'];

        // Generate random temporary password (10 chars)
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#';
        $tempPassword = '';
        $maxIdx = strlen($chars) - 1;
        for ($i = 0; $i < 10; $i++) {
            $tempPassword .= $chars[random_int(0, $maxIdx)];
        }

        $passwordHash = password_hash($tempPassword, PASSWORD_DEFAULT);
        $advisorId    = (int)$advisor['id'];
        $advisorPath  = rtrim((string)($advisor['path'] ?? '/' . $advisorId), '/') . '/';
        $advisorDepth = isset($advisor['depth']) ? (int)$advisor['depth'] : max(0, substr_count(trim($advisorPath, '/'), '/'));
        $studentDepth = $advisorDepth + 1;

        try {
            $pdo->beginTransaction();

            // 1. Insert student user into `users`
            $userSql = "INSERT INTO `users` (
                            `role`, `is_advisor`, `sponsor_id`, `path`, `depth`,
                            `full_name`, `email`, `phone`, `nic`, `address`, `password_hash`,
                            `must_change_pw`, `status`, `created_by`, `created_at`
                        ) VALUES (
                            'member', 0, :sponsor_id, :temp_path, :depth,
                            :full_name, :email, :phone, :nic, :address, :password_hash,
                            1, 'active', :created_by, NOW()
                        )";
            $userStmt = $pdo->prepare($userSql);
            $userStmt->execute([
                ':sponsor_id'    => $advisorId,
                ':temp_path'     => $advisorPath,
                ':depth'         => $studentDepth,
                ':full_name'     => $formData['full_name'],
                ':email'         => $formData['email'],
                ':phone'         => $formData['phone'],
                ':nic'           => $formData['nic'],
                ':address'       => $formData['address'],
                ':password_hash' => $passwordHash,
                ':created_by'    => $advisorId,
            ]);

            $newStudentId = (int)$pdo->lastInsertId();
            $studentPath  = $advisorPath . $newStudentId . '/';

            $pathStmt = $pdo->prepare('UPDATE `users` SET `path` = :path WHERE `id` = :id');
            $pathStmt->execute([
                ':path' => $studentPath,
                ':id'   => $newStudentId,
            ]);

            // Generate unique Payment Code (e.g., PAY-8F3A9C21) & calculate initial payable amount
            $paymentCode = generate_enrollment_payment_code($pdo);
            $payableNow  = $formData['payment_plan'] === 'half'
                ? round(($courseFee * $halfPaymentPercent) / 100, 2)
                : $courseFee;
            $payUrl = BASE_URL . '/pay.php?code=' . urlencode($paymentCode);

            // 2. Insert enrollment into `enrollments` (`payment_code` & `student_id`)
            $enrollSql = "INSERT INTO `enrollments` (
                              `payment_code`, `student_id`, `course_id`, `registered_by`, `delivery_mode`, `payment_plan`,
                              `total_fee`, `paid_amount`, `status`, `created_at`
                          ) VALUES (
                              :payment_code, :student_id, :course_id, :registered_by, :delivery_mode, :payment_plan,
                              :total_fee, 0.00, 'pending', NOW()
                          )";
            $enrollStmt = $pdo->prepare($enrollSql);
            $enrollStmt->execute([
                ':payment_code'  => $paymentCode,
                ':student_id'    => $newStudentId,
                ':course_id'     => (int)$selectedCourse['id'],
                ':registered_by' => $advisorId,
                ':delivery_mode' => $formData['delivery_mode'],
                ':payment_plan'  => $formData['payment_plan'],
                ':total_fee'     => number_format($courseFee, 2, '.', ''),
            ]);

            $enrollmentId = (int)$pdo->lastInsertId();

            // 3. Queue Welcome + Payment Code + Gateway Pay Link email to student
            queue_email(
                $formData['email'],
                $newStudentId,
                'welcome',
                'Welcome to ' . APP_NAME . ' - Registration & Payment Code (' . $paymentCode . ')',
                [
                    'name'          => $formData['full_name'],
                    'email'         => $formData['email'],
                    'temp_password' => $tempPassword,
                    'course_title'  => $selectedCourse['title'],
                    'advisor_name'  => $advisor['full_name'],
                    'delivery_mode' => $formData['delivery_mode'],
                    'payment_plan'  => $formData['payment_plan'],
                    'total_fee'     => $courseFee,
                    'payable_now'   => $payableNow,
                    'payment_code'  => $paymentCode,
                    'pay_url'       => $payUrl,
                ]
            );

            // 4. Queue Confirmation email to advisor
            queue_email(
                $advisor['email'],
                $advisorId,
                'advisor_registration_confirmation',
                APP_NAME . ' - Student Registration Confirmation (' . $formData['full_name'] . ')',
                [
                    'name'          => $advisor['full_name'],
                    'student_name'  => $formData['full_name'],
                    'student_email' => $formData['email'],
                    'student_phone' => $formData['phone'],
                    'course_title'  => $selectedCourse['title'],
                    'delivery_mode' => $formData['delivery_mode'],
                    'payment_plan'  => $formData['payment_plan'],
                    'total_fee'     => $courseFee,
                    'payment_code'  => $paymentCode,
                    'pending_url'   => BASE_URL . '/advisor/submit_payment.php?enrollment_id=' . $enrollmentId,
                ]
            );

            // 5. Audit log
            audit_log('advisor_registered_student', 'enrollments', $enrollmentId, [
                'advisor_id'    => $advisorId,
                'student_id'    => $newStudentId,
                'student_email' => $formData['email'],
                'course_id'     => (int)$selectedCourse['id'],
                'course_type'   => $selectedCourse['course_type'] ?? 'main',
                'payment_code'  => $paymentCode,
                'delivery_mode' => $formData['delivery_mode'],
                'payment_plan'  => $formData['payment_plan'],
                'total_fee'     => $courseFee,
            ]);

            $pdo->commit();

            $_SESSION['new_student_credentials'] = [
                'student_id'    => $newStudentId,
                'enrollment_id' => $enrollmentId,
                'payment_code'  => $paymentCode,
                'pay_url'       => $payUrl,
                'payable_now'   => $payableNow,
                'full_name'     => $formData['full_name'],
                'email'         => $formData['email'],
                'temp_password' => $tempPassword,
                'course_title'  => $selectedCourse['title'],
                'delivery_mode' => $formData['delivery_mode'],
                'payment_plan'  => $formData['payment_plan'],
                'total_fee'     => $courseFee,
            ];

            set_flash('success', 'Student registered! Welcome email with Payment Code (' . $paymentCode . ') has been queued.');
            redirect('/advisor/register_student.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Advisor Register Student Error: ' . $e->getMessage());
            $errors[] = 'Error registering student: ' . $e->getMessage();
        }
    }
}

$pageTitle  = 'Register New Student';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Register New Student</h3>
        <p class="text-muted small mb-0">Enroll a student under your advisor network and send their payment code &amp; login.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/advisor/dashboard.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
    </a>
</div>

<?php if ($createdStudentInfo !== null): ?>
    <div class="card border-success shadow-sm mb-4">
        <div class="card-header bg-success text-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="bi bi-check-circle-fill me-2"></i>Student Registered Successfully</h5>
            <span class="badge bg-light text-success">Enrollment #<?= (int)$createdStudentInfo['enrollment_id'] ?></span>
        </div>
        <div class="card-body p-4">
            <div class="alert alert-warning border-warning d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                <div>
                    <strong>Save or share these details now!</strong> An email with the Payment Code and login credentials has been queued for <strong><?= e_($createdStudentInfo['email']) ?></strong>.
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <div class="small text-muted text-uppercase fw-bold mb-2">Student Login &amp; Payment Code</div>
                        <p class="mb-1"><strong>Name:</strong> <?= e_($createdStudentInfo['full_name']) ?></p>
                        <p class="mb-2"><strong>Email:</strong> <?= e_($createdStudentInfo['email']) ?></p>
                        <p class="mb-2">
                            <strong>Gateway Payment Code:</strong>
                            <code class="fs-6 bg-primary-subtle text-primary px-2 py-1 border border-primary-subtle rounded fw-bold select-all"><?= e_($createdStudentInfo['payment_code']) ?></code>
                        </p>
                        <div class="d-flex align-items-center gap-2">
                            <strong>Temporary Password:</strong>
                            <code class="fs-6 bg-white px-2 py-1 border rounded text-danger select-all" id="tempPwText"><?= e_($createdStudentInfo['temp_password']) ?></code>
                            <button type="button" class="btn btn-sm btn-outline-dark" id="copyPwBtn" title="Copy Password">
                                <i class="bi bi-clipboard"></i> Copy
                            </button>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <div class="small text-muted text-uppercase fw-bold mb-2">Enrollment Details</div>
                        <p class="mb-1"><strong>Course:</strong> <?= e_($createdStudentInfo['course_title']) ?></p>
                        <p class="mb-1"><strong>Mode &amp; Plan:</strong> <?= e_(ucfirst($createdStudentInfo['delivery_mode'])) ?> / <?= e_(ucfirst($createdStudentInfo['payment_plan'])) ?> Payment</p>
                        <p class="mb-1"><strong>Total Fee:</strong> <?= e_(format_lkr($createdStudentInfo['total_fee'])) ?></p>
                        <p class="mb-0"><strong>Due Now:</strong> <strong class="text-primary"><?= e_(format_lkr($createdStudentInfo['payable_now'])) ?></strong> <span class="badge bg-warning text-dark ms-1">Pending Payment</span></p>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e_(BASE_URL) ?>/advisor/submit_payment.php?enrollment_id=<?= (int)$createdStudentInfo['enrollment_id'] ?>" class="btn btn-success">
                    <i class="bi bi-upload me-1"></i> Upload Bank Deposit Receipt
                </a>
                <a href="<?= e_($createdStudentInfo['pay_url']) ?>" target="_blank" class="btn btn-outline-primary">
                    <i class="bi bi-credit-card me-1"></i> Open Gateway Payment Link
                </a>
                <a href="<?= e_(BASE_URL) ?>/advisor/register_student.php" class="btn btn-dark">
                    <i class="bi bi-person-plus me-1"></i> Register Another Student
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= e_($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (empty($activeCourses)): ?>
    <div class="alert alert-warning">
        There are currently no active courses available for enrollment. Please contact an administrator.
    </div>
<?php else: ?>
    <form method="POST" action="" novalidate>
        <?= csrf_field() ?>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3">
                        <h5 class="mb-0 fw-bold">Student Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="full_name" class="form-label fw-semibold">Full Name *</label>
                            <input type="text" class="form-control" id="full_name" name="full_name"
                                   value="<?= e_($formData['full_name']) ?>" required>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="email" class="form-label fw-semibold">Email Address *</label>
                                <input type="email" class="form-control" id="email" name="email"
                                       value="<?= e_($formData['email']) ?>" required>
                                <div class="form-text">Used as login username &amp; receives payment code.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="phone" class="form-label fw-semibold">Phone Number *</label>
                                <input type="text" class="form-control" id="phone" name="phone"
                                       placeholder="07XXXXXXXX"
                                       value="<?= e_($formData['phone']) ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="nic" class="form-label fw-semibold">NIC Number *</label>
                            <input type="text" class="form-control" id="nic" name="nic"
                                   placeholder="e.g., 200012345678 or 951234567V"
                                   value="<?= e_($formData['nic']) ?>" required>
                        </div>

                        <div class="mb-2">
                            <label for="address" class="form-label fw-semibold">Residential Address *</label>
                            <textarea class="form-control" id="address" name="address" rows="3" required><?= e_($formData['address']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3">
                        <h5 class="mb-0 fw-bold">Course &amp; Payment Plan</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="course_id" class="form-label fw-semibold">Select Course *</label>
                            <select class="form-select" id="course_id" name="course_id" required>
                                <option value="">-- Choose an Active Course --</option>
                                <?php if (!empty($mainCourses)): ?>
                                    <optgroup label="Main Courses (Core Programs)">
                                        <?php foreach ($mainCourses as $c): ?>
                                            <option value="<?= (int)$c['id'] ?>"
                                                    data-fee="<?= e_((string)$c['fee']) ?>"
                                                    data-mode="<?= e_($c['delivery']) ?>"
                                                    data-type="main"
                                                    data-duration="<?= e_((string)$c['duration_text']) ?>"
                                                    <?= (int)$formData['course_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                                                <?= e_($c['title']) ?> (<?= e_(format_lkr($c['fee'], false)) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if (!empty($additionalCourses)): ?>
                                    <optgroup label="Additional Courses">
                                        <?php foreach ($additionalCourses as $c): ?>
                                            <option value="<?= (int)$c['id'] ?>"
                                                    data-fee="<?= e_((string)$c['fee']) ?>"
                                                    data-mode="<?= e_($c['delivery']) ?>"
                                                    data-type="additional"
                                                    data-duration="<?= e_((string)$c['duration_text']) ?>"
                                                    <?= (int)$formData['course_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                                                <?= e_($c['title']) ?> (<?= e_(format_lkr($c['fee'], false)) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="delivery_mode" class="form-label fw-semibold">Delivery Mode *</label>
                            <select class="form-select" id="delivery_mode" name="delivery_mode" required>
                                <option value="online" <?= $formData['delivery_mode'] === 'online' ? 'selected' : '' ?>>Online</option>
                                <option value="physical" <?= $formData['delivery_mode'] === 'physical' ? 'selected' : '' ?>>Physical</option>
                            </select>
                            <div class="form-text" id="deliveryModeHint">Available modes depend on the selected course.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">Payment Plan *</label>
                            <div class="form-check border rounded p-3 mb-2">
                                <input class="form-check-input" type="radio" name="payment_plan" id="plan_full" value="full"
                                       <?= $formData['payment_plan'] === 'full' ? 'checked' : '' ?>>
                                <label class="form-check-label d-block" for="plan_full">
                                    <span class="fw-semibold">Full Payment (100%)</span>
                                    <span class="d-block small text-muted" id="fullPlanAmount">Pay full course fee upfront</span>
                                </label>
                            </div>
                            <div class="form-check border rounded p-3">
                                <input class="form-check-input" type="radio" name="payment_plan" id="plan_half" value="half"
                                       <?= $formData['payment_plan'] === 'half' ? 'checked' : '' ?>>
                                <label class="form-check-label d-block" for="plan_half">
                                    <span class="fw-semibold">Half Payment (<?= e_((string)$halfPaymentPercent) ?>% Initial)</span>
                                    <span class="d-block small text-muted" id="halfPlanAmount">Pay initial installment now, balance later</span>
                                </label>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-person-check me-1"></i> Register Student &amp; Send Payment Code
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const courseSelect   = document.getElementById('course_id');
    const deliverySelect = document.getElementById('delivery_mode');
    const modeHint       = document.getElementById('deliveryModeHint');
    const fullPlanText   = document.getElementById('fullPlanAmount');
    const halfPlanText   = document.getElementById('halfPlanAmount');
    const halfPercent    = <?= json_encode($halfPaymentPercent) ?>;

    function formatLkr(val) {
        return 'LKR ' + Number(val).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function updateCourseConstraints() {
        if (!courseSelect || !deliverySelect) return;

        const selectedOption = courseSelect.options[courseSelect.selectedIndex];
        const supportedMode  = selectedOption ? selectedOption.getAttribute('data-mode') : '';
        const fee            = selectedOption ? parseFloat(selectedOption.getAttribute('data-fee') || '0') : 0;

        const onlineOpt   = deliverySelect.querySelector('option[value="online"]');
        const physicalOpt = deliverySelect.querySelector('option[value="physical"]');

        if (!supportedMode) {
            onlineOpt.disabled = false;
            physicalOpt.disabled = false;
            modeHint.textContent = 'Select a course to view supported delivery modes.';
            fullPlanText.textContent = 'Pay full course fee upfront';
            halfPlanText.textContent = 'Pay initial installment now, balance later';
            return;
        }

        if (supportedMode === 'online') {
            onlineOpt.disabled = false;
            physicalOpt.disabled = true;
            deliverySelect.value = 'online';
            modeHint.textContent = 'This course is available Online only.';
        } else if (supportedMode === 'physical') {
            onlineOpt.disabled = true;
            physicalOpt.disabled = false;
            deliverySelect.value = 'physical';
            modeHint.textContent = 'This course is available Physical only.';
        } else {
            onlineOpt.disabled = false;
            physicalOpt.disabled = false;
            modeHint.textContent = 'Supports both Online and Physical delivery.';
        }

        const initialHalf = (fee * halfPercent) / 100;
        fullPlanText.textContent = 'Total payable: ' + formatLkr(fee);
        halfPlanText.textContent = 'First installment (' + halfPercent + '%): ' + formatLkr(initialHalf);
    }

    if (courseSelect) {
        courseSelect.addEventListener('change', updateCourseConstraints);
        updateCourseConstraints();
    }

    const copyBtn = document.getElementById('copyPwBtn');
    const pwText  = document.getElementById('tempPwText');
    if (copyBtn && pwText) {
        copyBtn.addEventListener('click', function () {
            navigator.clipboard.writeText(pwText.textContent.trim()).then(() => {
                copyBtn.innerHTML = '<i class="bi bi-check2"></i> Copied';
                setTimeout(() => {
                    copyBtn.innerHTML = '<i class="bi bi-clipboard"></i> Copy';
                }, 2000);
            });
        });
    }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>