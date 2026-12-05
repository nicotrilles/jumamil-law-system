<?php
require_once __DIR__ . '/../includes/auth.php';
start_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('index.php'); }
require_csrf();
logout_user();
start_session();                       // fresh session just to carry the message below
flash('success', 'You have been signed out.');
redirect('auth/login.php');
