<?php
require_once __DIR__ . '/../includes/auth.php';
auth_logout();
start_session();
flash('info', 'You have been logged out.');
redirect(BASE_URL . 'public/login.php');