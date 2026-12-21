<?php
require __DIR__ . '/includes/bootstrap.php';

// Logout hanya lewat POST + token CSRF agar tidak bisa dipicu dari link luar.
if (is_post()) {
    csrf_check();
    logout_user();
}
redirect('login.php');
