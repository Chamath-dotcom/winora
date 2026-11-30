<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

logout_user();

// Start a fresh session solely to display the logout flash message
session_start();
set_flash('info', 'You have been securely logged out.');
redirect('/auth/login.php');