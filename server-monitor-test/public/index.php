<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
header('Location: ' . (isset($_SESSION['admin_id']) ? '/dashboard.php' : '/login.php'), true, 303);
exit;
