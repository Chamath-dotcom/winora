<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$pdo = db();

// Fetch active courses for optional subject pre-selection
$coursesStmt = $pdo->query('SELECT id, title FROM courses WHERE is_active = 1 ORDER BY title ASC');
$activeCourses = $coursesStmt->fetchAll();

$errors = [];
$submitted = false;
$formData = [
    'name'    => '',
    'email'   => '',
    'phone'   => '',
    'course'  => trim((string)($_GET['course'] ?? '')),
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Invalid or expired security token. Please refresh the page and try again.';
    } else {
        // Honeypot spam check (bots fill hidden 'website' field)
        $honeypot = trim((string)($_POST['website'] ?? ''));
        if ($honeypot !== '') {
            // Silently pretend success to waste bot resources without queuing spam
            set_flash('success', 'Thank you! Your message has been sent to our advisor team.');
            redirect('/contact.php');
        }

        $formData['name']    = trim((string)($_POST['name'] ?? ''));
        $formData['email']   = strtolower(trim((string)($_POST['email'] ?? '')));
        $formData['phone']   = trim((string)($_POST['phone'] ?? ''));
        $formData['course']  = trim((string)($_POST['course'] ?? ''));
        $formData['message'] = trim((string)($_POST['message'] ?? ''));

        if ($formData['name'] === '' || mb_strlen($formData['name']) < 2) {
            $errors[] = 'Please enter your full name.';
        }
        if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($formData['phone'] === '' || mb_strlen($formData['phone']) < 7) {
            $errors[] = 'Please enter a valid phone / WhatsApp number so an advisor can reach you.';
        }
        if ($formData['message'] === '' || mb_strlen($formData['message']) < 10) {
            $errors[] = 'Please enter a brief message (minimum 10 characters).';
        }

        if (empty($errors)) {
            // Find active super_admin email(s) to receive the inquiry
            $adminStmt = $pdo->query("SELECT id, full_name, email FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id ASC");
            $admins = $adminStmt->fetchAll();

            $subject = APP_NAME . ' - New Advisor Inquiry from ' . $formData['name'];
            $bodyHtml = '<h2 style="margin:0 0 12px;color:#1e293b;font-size:20px;">New Website Advisor Inquiry</h2>'
                . '<p style="color:#334155;line-height:1.6;">A prospective student has submitted a contact request on the public website:</p>'
                . '<table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;color:#334155;margin-bottom:16px;">'
                . '<tr><td width="32%" style="color:#64748b;">Full Name:</td><td><strong>' . e_($formData['name']) . '</strong></td></tr>'
                . '<tr><td style="color:#64748b;">Email:</td><td>' . e_($formData['email']) . '</td></tr>'
                . '<tr><td style="color:#64748b;">Phone / WhatsApp:</td><td><strong>' . e_($formData['phone']) . '</strong></td></tr>'
                . '<tr><td style="color:#64748b;">Interested Course:</td><td>' . e_($formData['course'] ?: 'General Inquiry') . '</td></tr>'
                . '</table>'
                . '<div style="background:#ffffff;border:1px solid #e2e8f0;padding:14px;border-radius:6px;font-size:14px;color:#0f172a;">'
                . '<strong>Message:</strong><br>' . nl2br(e_($formData['message']))
                . '</div>';

            if (!empty($admins)) {
                foreach ($admins as $adm) {
                    if (!empty($adm['email'])) {
                        queue_email((string)$adm['email'], (int)$adm['id'], 'generic', $subject, [
                            'name'      => (string)$adm['full_name'],
                            'body_html' => $bodyHtml,
                        ]);
                    }
                }
            } else {
                queue_email(MAIL_FROM_EMAIL, null, 'generic', $subject, [
                    'name'      => 'Winora Admin',
                    'body_html' => $bodyHtml,
                ]);
            }

            audit_log('public_contact_submitted', 'contact', null, [
                'name'   => $formData['name'],
                'email'  => $formData['email'],
                'phone'  => $formData['phone'],
                'course' => $formData['course'],
            ]);

            set_flash('success', 'Thank you! Your inquiry has been sent. A certified Winora advisor will contact you shortly.');
            redirect('/contact.php');
        }
    }
}

$pageTitle       = 'Contact an Advisor';
$metaDescription = 'Get in touch with a certified Winora advisor to register for courses and learn about flexible payment plans.';
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1120 0%, #1e293b 100%);">
    <div class="container py-2">
        <span class="badge bg-primary mb-2">Advisor Desk</span>
        <h1 class="display-5 fw-bold mb-2">Contact an Advisor</h1>
        <p class="lead text-white-50 mb-0" style="max-width: 640px;">
            Have questions about a course or ready to enroll? Send us your details and an authorized advisor will guide you through registration.
        </p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-5">
            <!-- Left: Contact Form -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4 p-md-5">
                        <h4 class="fw-bold mb-1">Request Advisor Assistance</h4>
                        <p class="text-muted small mb-4">Fill out the form below and we will get back to you via phone, WhatsApp, or email.</p>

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

                            <!-- Honeypot anti-spam trap (hidden from real users) -->
                            <div style="position: absolute; left: -9999px; opacity: 0;" aria-hidden="true">
                                <label for="website">Website</label>
                                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="mb-3">
                                <label for="name" class="form-label fw-semibold">Full Name *</label>
                                <input type="text" class="form-control" id="name" name="name"
                                       value="<?= e_($formData['name']) ?>" required>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="email" class="form-label fw-semibold">Email Address *</label>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?= e_($formData['email']) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="phone" class="form-label fw-semibold">Phone / WhatsApp Number *</label>
                                    <input type="text" class="form-control" id="phone" name="phone"
                                           placeholder="07XXXXXXXX"
                                           value="<?= e_($formData['phone']) ?>" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="course" class="form-label fw-semibold">Course of Interest</label>
                                <select class="form-select" id="course" name="course">
                                    <option value="">-- General Inquiry / Undecided --</option>
                                    <?php foreach ($activeCourses as $c): ?>
                                        <option value="<?= e_($c['title']) ?>" <?= $formData['course'] === $c['title'] ? 'selected' : '' ?>>
                                            <?= e_($c['title']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-4">
                                <label for="message" class="form-label fw-semibold">Your Message *</label>
                                <textarea class="form-control" id="message" name="message" rows="4"
                                          placeholder="Tell us your preferred delivery mode (Physical/Online) or any questions..."
                                          required><?= e_($formData['message']) ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-winora-primary btn-lg w-100">
                                <i class="bi bi-send-fill me-2"></i> Send Message to Advisor Team
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Right: Direct Contact Info & Portal Login Box -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm mb-4 p-4">
                    <h5 class="fw-bold mb-3">Direct Contact Information</h5>
                    <div class="d-flex gap-3 mb-3">
                        <div class="text-primary fs-4"><i class="bi bi-envelope-fill"></i></div>
                        <div>
                            <div class="small text-muted">Email Support</div>
                            <div class="fw-semibold"><?= e_(MAIL_FROM_EMAIL) ?></div>
                        </div>
                    </div>
                    <div class="d-flex gap-3 mb-3">
                        <div class="text-success fs-4"><i class="bi bi-geo-alt-fill"></i></div>
                        <div>
                            <div class="small text-muted">Location</div>
                            <div class="fw-semibold">Colombo, Sri Lanka</div>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <div class="text-info fs-4"><i class="bi bi-clock-fill"></i></div>
                        <div>
                            <div class="small text-muted">Advisory Hours</div>
                            <div class="fw-semibold">Monday – Saturday, 8:30 AM – 6:00 PM</div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm p-4 text-white" style="background: #0b1120;">
                    <h5 class="fw-bold mb-2">Already Registered?</h5>
                    <p class="small text-white-50 mb-3">
                        If an advisor has already created your account, sign in to access your courses or advisor dashboard.
                    </p>
                    <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light w-100 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i> Login to Portal
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>