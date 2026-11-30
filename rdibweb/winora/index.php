<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/includes/functions.php';

$pdo = db();

// Fetch up to 6 active courses using exact `delivery` column name
$coursesStmt = $pdo->prepare(
    'SELECT `id`, `title`, `slug`, `description`, `fee`, `delivery`, `duration_text`, `thumbnail`
     FROM `courses`
     WHERE `is_active` = 1
     ORDER BY `created_at` DESC
     LIMIT 6'
);
$coursesStmt->execute();
$featuredCourses = $coursesStmt->fetchAll();

// Fetch live summary counts for trust badges
$statsStmt = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM `courses` WHERE `is_active` = 1) AS active_courses,
        (SELECT COUNT(*) FROM `users` WHERE `is_advisor` = 1 AND `status` = 'active' AND `role` != 'super_admin') AS active_advisors,
        (SELECT COUNT(*) FROM `enrollments` WHERE `status` IN ('partially_paid', 'paid')) AS active_students"
);
$platformStats = $statsStmt->fetch() ?: ['active_courses' => 0, 'active_advisors' => 0, 'active_students' => 0];

$pageTitle = 'Home - Advisor-Guided Courses & Career Growth';
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<style>
    .hero-3d-section {
        background: radial-gradient(circle at 80% 20%, rgba(37, 99, 235, 0.28), transparent 45%),
                    radial-gradient(circle at 15% 80%, rgba(6, 182, 212, 0.2), transparent 40%),
                    #0b1120;
        color: #ffffff;
        position: relative;
        overflow: hidden;
    }
    #heroThreeCanvas {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        opacity: 0.7;
    }
    .hero-content-layer {
        position: relative;
        z-index: 2;
    }
    .hero-3d-stack {
        position: relative;
        transform-style: preserve-3d;
        transform: rotateY(-10deg) rotateX(6deg);
        transition: transform 0.35s ease;
    }
    .hero-3d-stack:hover {
        transform: rotateY(-3deg) rotateX(2deg);
    }
    .glass-card-dark {
        background: rgba(30, 41, 59, 0.78);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border: 1px solid rgba(255, 255, 255, 0.14);
        border-radius: 1rem;
    }
    .floating-badge-3d {
        transform: translateZ(35px);
        box-shadow: 0 20px 35px rgba(0, 0, 0, 0.35);
    }
    .step-number-circle {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        background: linear-gradient(135deg, #2563eb, #06b6d4);
        color: #ffffff;
        font-weight: 800;
        font-size: 1.15rem;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 8px 20px rgba(37, 99, 235, 0.3);
    }
</style>

<!-- 3D Hero Section -->
<section class="hero-3d-section py-5 py-lg-6">
    <canvas id="heroThreeCanvas"></canvas>

    <div class="container py-4 py-lg-5 hero-content-layer">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="badge rounded-pill px-3 py-2 mb-3 fw-semibold" style="background: rgba(6, 182, 212, 0.18); color: #67e8f9; border: 1px solid rgba(103, 232, 249, 0.3);">
                    <i class="bi bi-stars me-1"></i> Personal Advisor Guidance &bull; Online &amp; Physical Classes
                </span>

                <h1 class="display-4 fw-extrabold lh-sm mb-3">
                    Master In-Demand Skills with Dedicated <span style="background: linear-gradient(90deg, #60a5fa, #22d3ee); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Advisor Support</span>
                </h1>

                <p class="lead text-white-50 mb-4" style="max-width: 600px;">
                    Winora connects motivated students with certified advisors who guide your enrollment, payment plan, and learning journey from day one.
                </p>

                <div class="d-flex flex-wrap gap-3 mb-5">
                    <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-winora-primary btn-lg px-4 py-3">
                        <i class="bi bi-person-lines-fill me-2"></i> Contact an Advisor
                    </a>
                    <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light btn-lg px-4 py-3 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i> Login
                    </a>
                </div>

                <!-- Live Platform Metrics -->
                <div class="row g-3 pt-2 border-top border-secondary border-opacity-25" style="max-width: 540px;">
                    <div class="col-4">
                        <div class="fs-4 fw-bold text-white"><?= max(1, (int)$platformStats['active_courses']) ?>+</div>
                        <div class="small text-white-50">Active Courses</div>
                    </div>
                    <div class="col-4">
                        <div class="fs-4 fw-bold text-info"><?= max(1, (int)$platformStats['active_advisors']) ?>+</div>
                        <div class="small text-white-50">Certified Advisors</div>
                    </div>
                    <div class="col-4">
                        <div class="fs-4 fw-bold text-white"><?= max(10, (int)$platformStats['active_students']) ?>+</div>
                        <div class="small text-white-50">Enrolled Learners</div>
                    </div>
                </div>
            </div>

            <!-- Interactive 3D Floating Card Showcase -->
            <div class="col-lg-5 perspective-stage">
                <div class="hero-3d-stack p-4 glass-card-dark shadow-lg">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge bg-primary">Student Learning Portal</span>
                        <span class="small text-info fw-semibold"><i class="bi bi-shield-check me-1"></i>Verified Enrollment</span>
                    </div>

                    <div class="p-3 rounded-3 mb-3 floating-badge-3d" style="background: rgba(15, 23, 42, 0.9); border: 1px solid rgba(96, 165, 250, 0.25);">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded-3 bg-primary bg-opacity-25 text-primary p-3">
                                <i class="bi bi-journal-rich text-info fs-3"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-white">Structured Study Materials</div>
                                <div class="small text-white-50">PDFs, recorded video lessons &amp; mentor notes</div>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 rounded-3 mb-3" style="background: rgba(15, 23, 42, 0.7); border: 1px solid rgba(255, 255, 255, 0.08);">
                        <div class="d-flex justify-content-between small text-white-50 mb-1">
                            <span>Flexible Installment Option</span>
                            <span class="text-success fw-semibold">Full or Half Plan</span>
                        </div>
                        <div class="progress" style="height: 6px; background: rgba(255,255,255,0.1);">
                            <div class="progress-bar bg-info" style="width: 100%;"></div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between pt-2 small text-white-50">
                        <span><i class="bi bi-check-circle-fill text-success me-1"></i> Instant Portal Access on Approval</span>
                        <a href="<?= e_(BASE_URL) ?>/courses.php" class="text-info text-decoration-none fw-semibold">Explore &rarr;</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- How It Works in 4 Steps -->
<section class="py-5 bg-white border-bottom">
    <div class="container py-3">
        <div class="text-center mb-5">
            <span class="section-kicker">Simple Enrollment Process</span>
            <h2 class="fw-bold mb-2">How Winora Works in 4 Easy Steps</h2>
            <p class="text-muted mx-auto" style="max-width: 620px;">
                Every student is onboarded personally by an authorized Winora advisor to ensure you select the right course and payment plan.
            </p>
        </div>

        <div class="row g-4 perspective-stage">
            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border-0 shadow-sm tilt-3d-card p-3">
                    <div class="card-body">
                        <div class="step-number-circle mb-3">1</div>
                        <h5 class="fw-bold">Contact an Advisor</h5>
                        <p class="text-muted small mb-0">
                            Reach out through our contact form or connect directly with a certified Winora advisor to discuss your goals.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border-0 shadow-sm tilt-3d-card p-3">
                    <div class="card-body">
                        <div class="step-number-circle mb-3">2</div>
                        <h5 class="fw-bold">Register</h5>
                        <p class="text-muted small mb-0">
                            Your advisor creates your student account, enrolls you in your chosen course, and sends your login credentials.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border-0 shadow-sm tilt-3d-card p-3">
                    <div class="card-body">
                        <div class="step-number-circle mb-3">3</div>
                        <h5 class="fw-bold">Pay &amp; Submit Receipt</h5>
                        <p class="text-muted small mb-0">
                            Complete a Full or Half installment bank deposit and have your advisor upload the receipt for fast verification.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border-0 shadow-sm tilt-3d-card p-3">
                    <div class="card-body">
                        <div class="step-number-circle mb-3">4</div>
                        <h5 class="fw-bold">Start Learning</h5>
                        <p class="text-muted small mb-0">
                            Once verified, log in to access downloadable PDFs, video lectures, class links, and advisor mentorship.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Courses Preview from Database -->
<section class="py-5">
    <div class="container py-3">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-2">
            <div>
                <span class="section-kicker">Featured Programs</span>
                <h2 class="fw-bold mb-1">Explore Our Active Courses</h2>
                <p class="text-muted mb-0">Flexible physical and online delivery tailored to your schedule.</p>
            </div>
            <a href="<?= e_(BASE_URL) ?>/courses.php" class="btn btn-outline-primary fw-semibold">
                View All Courses <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>

        <?php if (empty($featuredCourses)): ?>
            <div class="card border-0 shadow-sm p-5 text-center">
                <p class="text-muted mb-3">New courses are currently being scheduled. Contact an advisor for upcoming batch dates.</p>
                <div>
                    <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-winora-primary">Contact an Advisor</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4 perspective-stage">
                <?php foreach ($featuredCourses as $course): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 border-0 shadow-sm tilt-3d-card overflow-hidden">
                            <?php if (!empty($course['thumbnail'])): ?>
                                <img src="<?= e_(PUBLIC_UPLOAD_URL . '/' . basename($course['thumbnail'])) ?>"
                                     alt="<?= e_($course['title']) ?>"
                                     class="card-img-top object-fit-cover"
                                     style="height: 195px;"
                                     loading="lazy">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center text-white"
                                     style="height: 195px; background: linear-gradient(135deg, #1e293b, #2563eb);">
                                    <i class="bi bi-mortarboard-fill fs-1 opacity-75"></i>
                                </div>
                            <?php endif; ?>

                            <div class="card-body d-flex flex-column p-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <?php
                                    $modeLabels = [
                                        'online'   => ['bg-primary-subtle text-primary', 'Online'],
                                        'physical' => ['bg-info-subtle text-info', 'Physical'],
                                        'both'     => ['bg-dark text-white', 'Online & Physical'],
                                    ];
                                    [$mClass, $mText] = $modeLabels[$course['delivery']] ?? ['bg-secondary text-white', ucfirst((string)$course['delivery'])];
                                    ?>
                                    <span class="badge <?= e_($mClass) ?>"><?= e_($mText) ?></span>
                                    <?php if (!empty($course['duration_text'])): ?>
                                        <span class="small text-muted"><i class="bi bi-clock me-1"></i><?= e_($course['duration_text']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <h5 class="fw-bold mb-2">
                                    <a href="<?= e_(BASE_URL) ?>/course.php?slug=<?= urlencode($course['slug']) ?>" class="text-decoration-none text-dark stretched-link">
                                        <?= e_($course['title']) ?>
                                    </a>
                                </h5>

                                <p class="text-muted small flex-grow-1 mb-3">
                                    <?= e_(mb_strimwidth((string)$course['description'], 0, 125, '...')) ?>
                                </p>

                                <div class="pt-3 border-top d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="small text-muted d-block" style="font-size: 0.72rem;">Course Fee</span>
                                        <span class="fw-bold text-primary fs-6"><?= e_(format_lkr($course['fee'])) ?></span>
                                    </div>
                                    <span class="btn btn-sm btn-outline-primary">Details &rarr;</span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Why Winora Section -->
<section class="py-5 bg-white border-top">
    <div class="container py-3">
        <div class="row align-items-center g-5">
            <div class="col-lg-5">
                <span class="section-kicker">Why Choose Winora</span>
                <h2 class="fw-bold mb-3">Built for Student Success &amp; Long-Term Growth</h2>
                <p class="text-muted mb-4">
                    Unlike impersonal course marketplaces, Winora pairs quality curriculum with dedicated human guidance and a pathway to grow into a certified advisor yourself.
                </p>
                <a href="<?= e_(BASE_URL) ?>/about.php" class="btn btn-outline-dark fw-semibold">
                    Learn More About Winora
                </a>
            </div>

            <div class="col-lg-7">
                <div class="row g-3">
                    <div class="col-sm-6">
                        <div class="p-4 rounded-3 bg-light h-100 border">
                            <i class="bi bi-person-check-fill text-primary fs-3 mb-2 d-block"></i>
                            <h6 class="fw-bold">1-on-1 Advisor Onboarding</h6>
                            <p class="small text-muted mb-0">Get help picking the right course format, schedule, and payment plan before you commit.</p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-4 rounded-3 bg-light h-100 border">
                            <i class="bi bi-wallet2 text-success fs-3 mb-2 d-block"></i>
                            <h6 class="fw-bold">Half-Payment Installments</h6>
                            <p class="small text-muted mb-0">Start learning immediately with an initial partial payment and settle the balance later.</p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-4 rounded-3 bg-light h-100 border">
                            <i class="bi bi-laptop text-info fs-3 mb-2 d-block"></i>
                            <h6 class="fw-bold">Hybrid Physical &amp; Online</h6>
                            <p class="small text-muted mb-0">Attend in-person workshops or learn remotely with full access to digital study materials.</p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-4 rounded-3 bg-light h-100 border">
                            <i class="bi bi-award-fill text-warning fs-3 mb-2 d-block"></i>
                            <h6 class="fw-bold">Graduate to Advisor</h6>
                            <p class="small text-muted mb-0">Paid students who excel can be promoted to advisors and earn commissions helping others.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Bottom CTA Banner -->
<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1120 0%, #1e3a8a 100%);">
    <div class="container py-3 text-center">
        <h2 class="fw-bold mb-3">Ready to Enroll in Your Next Course?</h2>
        <p class="text-white-50 mx-auto mb-4" style="max-width: 580px;">
            Connect with an advisor today to register your account or sign in if you already have your credentials.
        </p>
        <div class="d-flex justify-content-center flex-wrap gap-3">
            <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-winora-primary btn-lg px-4">
                <i class="bi bi-chat-dots-fill me-2"></i> Contact an Advisor
            </a>
            <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light btn-lg px-4 fw-semibold">
                <i class="bi bi-box-arrow-in-right me-2"></i> Login
            </a>
        </div>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('heroThreeCanvas');
    if (!canvas || typeof THREE === 'undefined') return;

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) return;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(55, canvas.clientWidth / canvas.clientHeight, 0.1, 1000);
    camera.position.z = 28;

    const renderer = new THREE.WebGLRenderer({ canvas: canvas, alpha: true, antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.setSize(canvas.clientWidth, canvas.clientHeight);

    const geo = new THREE.IcosahedronGeometry(9, 1);
    const mat = new THREE.MeshBasicMaterial({
        color: 0x3b82f6,
        wireframe: true,
        transparent: true,
        opacity: 0.25
    });
    const mesh = new THREE.Mesh(geo, mat);
    mesh.position.set(9, 0, 0);
    scene.add(mesh);

    const ringGeo = new THREE.TorusGeometry(13, 0.06, 16, 100);
    const ringMat = new THREE.MeshBasicMaterial({
        color: 0x06b6d4,
        transparent: true,
        opacity: 0.3
    });
    const ring = new THREE.Mesh(ringGeo, ringMat);
    ring.position.set(9, 0, 0);
    ring.rotation.x = 1.1;
    scene.add(ring);

    let mouseX = 0;
    let mouseY = 0;
    document.addEventListener('mousemove', (e) => {
        mouseX = (e.clientX / window.innerWidth - 0.5) * 0.6;
        mouseY = (e.clientY / window.innerHeight - 0.5) * 0.6;
    });

    window.addEventListener('resize', () => {
        if (!canvas.parentElement) return;
        const w = canvas.parentElement.clientWidth;
        const h = canvas.parentElement.clientHeight;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    });

    function animate() {
        requestAnimationFrame(animate);
        mesh.rotation.y += 0.003;
        mesh.rotation.x += 0.0015;
        ring.rotation.z -= 0.002;
        mesh.position.x = 9 + mouseX * 2;
        mesh.position.y = -mouseY * 2;
        renderer.render(scene, camera);
    }
    animate();
});
</script>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>