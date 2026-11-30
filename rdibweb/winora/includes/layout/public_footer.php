<?php
declare(strict_types=1);
?>
<footer class="mt-auto text-white pt-5 pb-4" style="background-color: #0b1120; border-top: 1px solid rgba(255,255,255,0.08);">
    <div class="container">
        <div class="row g-4 pb-4 border-bottom border-secondary border-opacity-25">
            <div class="col-lg-4">
                <a class="d-inline-flex align-items-center gap-2 text-white text-decoration-none fw-bold fs-4 mb-3" href="<?= e_(BASE_URL) ?>/">
                    <span class="brand-mark"><i class="bi bi-layers-fill"></i></span>
                    <span><?= e_(APP_NAME) ?></span>
                </a>
                <p class="text-white-50 small mb-3" style="max-width: 340px;">
                    Empowering learners and mentors through structured career courses, flexible payment plans, and a transparent advisor network.
                </p>
                <div class="d-flex gap-2">
                    <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-sm btn-winora-primary">Contact an Advisor</a>
                    <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-sm btn-outline-light">Portal Login</a>
                </div>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <h6 class="text-uppercase fw-bold small text-white-50 mb-3">Platform</h6>
                <ul class="list-unstyled small d-flex flex-column gap-2">
                    <li><a href="<?= e_(BASE_URL) ?>/" class="text-decoration-none text-light opacity-75">Home</a></li>
                    <li><a href="<?= e_(BASE_URL) ?>/courses.php" class="text-decoration-none text-light opacity-75">Course Catalog</a></li>
                    <li><a href="<?= e_(BASE_URL) ?>/how_it_works.php" class="text-decoration-none text-light opacity-75">How It Works</a></li>
                    <li><a href="<?= e_(BASE_URL) ?>/about.php" class="text-decoration-none text-light opacity-75">About Us</a></li>
                </ul>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <h6 class="text-uppercase fw-bold small text-white-50 mb-3">Enrollment</h6>
                <ul class="list-unstyled small d-flex flex-column gap-2">
                    <li><a href="<?= e_(BASE_URL) ?>/contact.php" class="text-decoration-none text-light opacity-75">Request an Advisor</a></li>
                    <li><a href="<?= e_(BASE_URL) ?>/how_it_works.php#payment-plans" class="text-decoration-none text-light opacity-75">Full &amp; Half Payment Plans</a></li>
                    <li><a href="<?= e_(BASE_URL) ?>/auth/login.php" class="text-decoration-none text-light opacity-75">Student &amp; Advisor Sign In</a></li>
                </ul>
            </div>

            <div class="col-md-4 col-lg-3">
                <h6 class="text-uppercase fw-bold small text-white-50 mb-3">Get in Touch</h6>
                <ul class="list-unstyled small text-white-50 d-flex flex-column gap-2">
                    <li><i class="bi bi-geo-alt text-info me-2"></i> Colombo, Sri Lanka</li>
                    <li><i class="bi bi-envelope text-info me-2"></i> <?= e_(MAIL_FROM_EMAIL) ?></li>
                    <li><i class="bi bi-clock text-info me-2"></i> Mon – Sat: 8:30 AM – 6:00 PM</li>
                </ul>
            </div>
        </div>

        <div class="pt-3 d-flex flex-column flex-sm-row justify-content-between align-items-center small text-white-50">
            <span>&copy; <?= date('Y') ?> <?= e_(APP_NAME) ?>. All rights reserved.</span>
            <span>Advisor-Guided Learning Platform</span>
        </div>
    </div>
</footer>

<!-- Bootstrap 5.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<!-- Lightweight 3D Card Parallax / Tilt Engine -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) return;

    document.querySelectorAll('.tilt-3d-card').forEach(card => {
        card.addEventListener('mousemove', function (e) {
            const rect = card.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            const centerX = rect.width / 2;
            const centerY = rect.height / 2;
            const rotateX = ((y - centerY) / centerY) * -5;
            const rotateY = ((x - centerX) / centerX) * 5;
            card.style.transform = `perspective(1000px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) translateY(-4px)`;
        });

        card.addEventListener('mouseleave', function () {
            card.style.transform = 'perspective(1000px) rotateX(0deg) rotateY(0deg) translateY(0px)';
        });
    });
});
</script>
</body>
</html>