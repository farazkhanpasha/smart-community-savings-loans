<?php
require_once __DIR__ . '/../includes/functions.php';

// Logged-in users go straight to their dashboard.
if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

// Everyone else gets the landing page.
redirect(BASE_URL . 'public/landing.php');