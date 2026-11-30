<?php
declare(strict_types=1);
?>
<div class="sidebar-heading">Advisor Portal</div>
<ul class="nav flex-column">
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/dashboard.php') ?>" href="<?= e_(BASE_URL) ?>/advisor/dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/register_student.php') ?>" href="<?= e_(BASE_URL) ?>/advisor/register_student.php">
            <i class="bi bi-person-plus"></i> Student Registration
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/pending.php') || is_active_nav('/advisor/submit_payment.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/advisor/pending.php">
            <i class="bi bi-hourglass-split"></i> Pending Registration
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/my_students.php') ?>" href="<?= e_(BASE_URL) ?>/advisor/my_students.php">
            <i class="bi bi-people"></i> Registered Students
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/downline.php') || is_active_nav('/advisor/recommend.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/advisor/downline.php">
            <i class="bi bi-diagram-3"></i> Service Group
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/advisor/earnings.php') || is_active_nav('/advisor/payouts.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/advisor/earnings.php">
            <i class="bi bi-cash-stack"></i> Income
        </a>
    </li>
</ul>