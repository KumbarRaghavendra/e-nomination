<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
unset($_SESSION['police_officer']);
session_regenerate_id(true);
header('Location: ' . appUrl('/police/login.php'));
exit;
