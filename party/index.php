<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

redirect(currentPartyAdmin() ? '/party/dashboard.php' : '/party/login.php');
