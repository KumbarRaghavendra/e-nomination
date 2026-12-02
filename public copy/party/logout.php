<?php
session_start();
$_SESSION = [];
session_destroy();
header('Location: /party/login.php');
exit;
