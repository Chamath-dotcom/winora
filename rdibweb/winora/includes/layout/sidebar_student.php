<?php
declare(strict_types=1);
?>
<div class="sidebar-heading">Student Portal</div>
<ul class="nav flex-column">
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/dashboard.php') ?>" href="<?= e_(BASE_URL) ?>/student/dashboard.php">
            <i class="bi bi-house-door"></i> Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/catalog.php') ?>" href="<?= e_(BASE_URL) ?>/student/catalog.php">
            <i class="bi bi-grid"></i> Course Catalog
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/my_courses.php') ?>" href="<?= e_(BASE_URL) ?>/student/my_courses.php">
            <i class="bi bi-play-circle"></i> My Enrolled Courses
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/orders.php') ?>" href="<?= e_(BASE_URL) ?>/student/orders.php">
            <i class="bi bi-bag-check"></i> Order History
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/become_advisor.php') ?>" href="<?= e_(BASE_URL) ?>/student/become_advisor.php">
            <i class="bi bi-award"></i> Advisor Program
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/student/profile.php') ?>" href="<?= e_(BASE_URL) ?>/student/profile.php">
            <i class="bi bi-person-gear"></i> Profile &amp; Security
        </a>
    </li>
</ul>