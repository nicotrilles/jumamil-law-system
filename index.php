<?php
require_once __DIR__ . '/includes/auth.php';
start_session();
redirect(current_user() ? 'dashboard/' : 'auth/login.php');
