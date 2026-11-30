<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/functions.php';

// Expected variables before including header.php:
// $pageTitle (string), $layoutRole ('admin' | 'advisor' | 'student' | 'public')
$pageTitle  = $pageTitle ?? 'Dashboard';
$layoutRole = $layoutRole ?? 'public';
$userName   = $_SESSION['user_name'] ?? 'Guest';
$userRole   = $_SESSION['user_role'] ?? '';
$isAdvisor  = !empty($_SESSION['is_advisor']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e_($pageTitle) ?> | <?= e_(APP_NAME) ?></title>
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .sidebar-wrapper {
            width: 260px;
            min-height: calc(100vh - 56px);
            background-color: #1e293b;
            color: #cbd5e1;
            flex-shrink: 0;
        }
        .sidebar-wrapper .nav-link {
            color: #cbd5e1;
            border-radius: 0.375rem;
            padding: 0.6rem 0.9rem;
            margin-bottom: 0.2rem;
            display: flex;
            align-items: center;
            gap: 0.65rem;
            font-size: 0.925rem;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .sidebar-wrapper .nav-link:hover {
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }
        .sidebar-wrapper .nav-link.active {
            background-color: #2563eb;
            color: #ffffff;
            font-weight: 500;
        }
        .sidebar-heading {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            padding: 0.75rem 0.9rem 0.35rem;
            font-weight: 700;
        }
        .main-content {
            flex-grow: 1;
            min-width: 0;
        }
        @media (max-width: 991.98px) {
            .sidebar-wrapper {
                width: 100%;
                min-height: auto;
            }
        }
    </style>
</head>
<body>

<!-- Top Navigation Bar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark border-bottom border-secondary sticky-top">
    <div class="container-fluid">
        <?php if ($layoutRole !== 'public'): ?>
            <button class="btn btn-outline-light btn-sm d-lg-none me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar">
                <i class="bi bi-list fs-5"></i>
            </button>
        <?php endif; ?>

        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e_(BASE_URL) ?>/">
            <i class="bi bi-mortarboard-fill text-primary"></i>
            <span><?= e_(APP_NAME) ?></span>
        </a>

        <div class="ms-auto d-flex align-items-center gap-3">
            <?php if (!empty($_SESSION['user_id'])): ?>
                <!-- Role Switcher Pills -->
                <div class="d-none d-md-flex btn-group btn-group-sm" role="group" aria-label="Portal Switcher">
                    <?php if (in_array($userRole, ['super_admin', 'staff'], true)): ?>
                        <a href="<?= e_(BASE_URL) ?>/admin/dashboard.php" class="btn <?= $layoutRole === 'admin' ? 'btn-primary' : 'btn-outline-secondary text-light' ?>">Admin</a>
                    <?php endif; ?>
                    <?php if ($isAdvisor): ?>
                        <a href="<?= e_(BASE_URL) ?>/advisor/dashboard.php" class="btn <?= $layoutRole === 'advisor' ? 'btn-primary' : 'btn-outline-secondary text-light' ?>">Advisor</a>
                    <?php endif; ?>
                    <a href="<?= e_(BASE_URL) ?>/student/dashboard.php" class="btn <?= $layoutRole === 'student' ? 'btn-primary' : 'btn-outline-secondary text-light' ?>">Student</a>
                </div>

                <!-- User Dropdown -->
                <div class="dropdown">
                    <button class="btn btn-dark btn-sm dropdown-toggle d-flex align-items-center gap-2 border border-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle"></i>
                        <span><?= e_($userName) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                        <li><h6 class="dropdown-header">Signed in as <?= e_(ucfirst(str_replace('_', ' ', $userRole))) ?></h6></li>
                        <li><a class="dropdown-item" href="<?= e_(BASE_URL) ?>/student/profile.php"><i class="bi bi-person me-2"></i>My Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= e_(BASE_URL) ?>/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </div>
            <?php else: ?>
                <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light btn-sm">Login</a>
                <a href="<?= e_(BASE_URL) ?>/auth/register.php" class="btn btn-primary btn-sm">Register</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="d-flex flex-grow-1">
    <?php if ($layoutRole !== 'public'): ?>
        <!-- Desktop Sidebar -->
        <aside class="sidebar-wrapper d-none d-lg-block p-3">
            <?php
            $sidebarFile = __DIR__ . '/sidebar_' . basename($layoutRole) . '.php';
            if (is_file($sidebarFile)) {
                require $sidebarFile;
            }
            ?>
        </aside>

        <!-- Mobile Offcanvas Sidebar -->
        <div class="offcanvas offcanvas-start bg-dark text-white" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
            <div class="offcanvas-header border-bottom border-secondary">
                <h5 class="offcanvas-title" id="mobileSidebarLabel"><?= e_(APP_NAME) ?> Menu</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body sidebar-wrapper p-3">
                <?php
                if (is_file($sidebarFile)) {
                    require $sidebarFile;
                }
                ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Main Content Area -->
    <main class="main-content p-3 p-md-4">
        <div class="container-fluid">
            <!-- Flash Alerts -->
            <?php foreach (get_flashes() as $flash): ?>
                <?php
                $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
                ?>
                <div class="alert alert-<?= e_($alertType) ?> alert-dismissible fade show shadow-sm" role="alert">
                    <?= e_($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>