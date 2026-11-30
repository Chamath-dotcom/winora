<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle       = 'About Winora';
$metaDescription = 'Learn about Winora, our mission to make career education accessible through advisor mentorship, and our multi-level learning community.';
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1120 0%, #1e293b 100%);">
    <div class="container py-3">
        <span class="badge bg-primary mb-2">About Us</span>
        <h1 class="display-5 fw-bold mb-3">Bridging Quality Education &amp; Personal Mentorship</h1>
        <p class="lead text-white-50 mb-0" style="max-width: 680px;">
            Winora combines structured, practical courses with a dedicated network of advisors who support every learner from registration through graduation.
        </p>
    </div>
</section>

<section class="py-5">
    <div class="container py-2">
        <div class="row g-5 align-items-center mb-5">
            <div class="col-lg-6">
                <span class="section-kicker">Our Mission</span>
                <h2 class="fw-bold mb-3">Education Guided by Real People</h2>
                <p class="text-muted">
                    Many online learners struggle when left alone without guidance. At Winora, every student is onboarded by a registered advisor who explains course outcomes, assists with flexible payment options, and stays connected throughout the program.
                </p>
                <p class="text-muted mb-4">
                    By eliminating unguided self-signups and verifying every enrollment, we maintain high completion rates, clear communication, and a trusted learning environment.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-winora-primary px-4">Contact an Advisor</a>
                    <a href="<?= e_(BASE_URL) ?>/courses.php" class="btn btn-outline-secondary px-4">Browse Courses</a>
                </div>
            </div>

            <div class="col-lg-6 perspective-stage">
                <div class="card border-0 shadow-sm tilt-3d-card p-4 bg-white">
                    <h5 class="fw-bold mb-3">Our Core Pillars</h5>
                    <div class="d-flex gap-3 mb-3">
                        <div class="text-primary fs-4"><i class="bi bi-shield-check"></i></div>
                        <div>
                            <h6 class="fw-bold mb-1">Verified &amp; Transparent Enrollment</h6>
                            <p class="small text-muted mb-0">Every payment receipt is reviewed by our administration team, giving students immediate confirmation and full audit transparency.</p>
                        </div>
                    </div>
                    <div class="d-flex gap-3 mb-3">
                        <div class="text-success fs-4"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <h6 class="fw-bold mb-1">Community-Driven Growth</h6>
                            <p class="small text-muted mb-0">Students who complete their courses can be promoted to advisors, creating sustainable earning opportunities through direct and team mentorship.</p>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <div class="text-info fs-4"><i class="bi bi-journal-code"></i></div>
                        <div>
                            <h6 class="fw-bold mb-1">Practical Curriculum</h6>
                            <p class="small text-muted mb-0">Delivered in Physical, Online, or Hybrid modes with organized PDFs, video lessons, and reference materials.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>