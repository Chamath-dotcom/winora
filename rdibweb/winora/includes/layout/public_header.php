<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/functions.php';

$pageTitle       = $pageTitle ?? 'Learn & Grow with Winora';
$metaDescription = $metaDescription ?? 'Winora is a modern learning and advisor network platform offering practical physical and online courses across Sri Lanka.';
$isLoggedIn      = !empty($_SESSION['user_id']);
$userRole        = $_SESSION['user_role'] ?? '';
$isAdvisor       = !empty($_SESSION['is_advisor']);

// Determine portal URL if already signed in
$portalUrl = BASE_URL . '/student/dashboard.php';
if (in_array($userRole, ['super_admin', 'staff'], true)) {
    $portalUrl = BASE_URL . '/admin/dashboard.php';
} elseif ($isAdvisor) {
    $portalUrl = BASE_URL . '/advisor/dashboard.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e_($metaDescription) ?>">
    <title><?= e_($pageTitle) ?> | <?= e_(APP_NAME) ?></title>
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --winora-navy: #0b1120;
            --winora-slate: #1e293b;
            --winora-primary: #2563eb;
            --winora-primary-dark: #1d4ed8;
            --winora-accent: #06b6d4;
            --winora-surface: #f8fafc;
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--winora-surface);
            color: #0f172a;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        /* Glassmorphic Sticky Navbar */
        .public-navbar {
            background: rgba(11, 17, 32, 0.94);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .public-navbar .nav-link {
            color: #cbd5e1;
            font-weight: 500;
            font-size: 0.95rem;
            padding: 0.5rem 0.9rem;
            transition: color 0.2s ease;
        }
        .public-navbar .nav-link:hover,
        .public-navbar .nav-link.active {
            color: #ffffff;
        }
        .brand-mark {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--winora-primary), var(--winora-accent));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-weight: 800;
            box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35);
        }
        /* 3D Perspective & Interactive Tilt Cards */
        .perspective-stage {
            perspective: 1200px;
        }
        .tilt-3d-card {
            transform-style: preserve-3d;
            transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.25s ease;
            will-change: transform;
        }
        .tilt-3d-card:hover {
            box-shadow: 0 22px 45px -12px rgba(15, 23, 42, 0.16) !important;
        }
        .btn-winora-primary {
            background: linear-gradient(135deg, var(--winora-primary), var(--winora-primary-dark));
            border: none;
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 8px 20px -4px rgba(37, 99, 235, 0.45);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-winora-primary:hover {
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 12px 24px -4px rgba(37, 99, 235, 0.55);
        }
        .section-kicker {
            display: inline-block;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.09em;
            color: var(--winora-primary);
            background: rgba(37, 99, 235, 0.1);
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            margin-bottom: 0.75rem;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark public-navbar sticky-top py-3">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold fs-4 text-white" href="<?= e_(BASE_URL) ?>/">
            <span class="brand-mark"><i class="bi bi-layers-fill"></i></span>
            <span><?= e_(APP_NAME) ?></span>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavMenu" aria-controls="publicNavMenu" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNavMenu">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= is_active_nav('/index.php') || is_active_nav('/') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= is_active_nav('/courses.php') || is_active_nav('/course.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/courses.php">Courses</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= is_active_nav('/how_it_works.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/how_it_works.php">How It Works</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= is_active_nav('/about.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/about.php">About</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= is_active_nav('/contact.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/contact.php">Contact</a>
                </li>
            </ul>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($isLoggedIn): ?>
                    <a href="<?= e_($portalUrl) ?>" class="btn btn-winora-primary btn-sm px-3 py-2">
                        <i class="bi bi-speedometer2 me-1"></i> Go to Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light btn-sm px-3 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Login
                    </a>
                    <a href="<?= e_(BASE_URL) ?>/contact.php" class="btn btn-winora-primary btn-sm px-3 py-2">
                        <i class="bi bi-chat-dots-fill me-1"></i> Contact an Advisor
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<?php $flashes = get_flashes(); ?>
<?php if (!empty($flashes)): ?>
    <div class="container mt-3">
        <?php foreach ($flashes as $flash): ?>
            <?php $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info'; ?>
            <div class="alert alert-<?= e_($alertType) ?> alert-dismissible fade show shadow-sm mb-2" role="alert">
                <?= e_($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>