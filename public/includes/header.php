<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/functions.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Election Nomination</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/styles.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="/">Election Nomination</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <?php if (currentUser()): ?>
                    <li class="nav-item"><a href="/public/dashboard.php" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="/public/new_nomination.php" class="nav-link">New Nomination</a></li>
                    <li class="nav-item"><a href="/public/tracking.php" class="nav-link">Track Status</a></li>
                    <li class="nav-item"><a href="/public/final_list.php" class="nav-link">Final List</a></li>
                    <li class="nav-item"><a href="/public/logout.php" class="nav-link">Logout</a></li>
                <?php elseif (currentPartyAdmin()): ?>
                    <li class="nav-item"><a href="/party/dashboard.php" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="/party/nominations.php" class="nav-link">Nominations</a></li>
                    <li class="nav-item"><a href="/party/logout.php" class="nav-link">Logout</a></li>
                <?php elseif (currentAdmin()): ?>
                    <li class="nav-item"><a href="/admin/dashboard.php" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="/admin/nominations.php" class="nav-link">Nominations</a></li>
                    <li class="nav-item"><a href="/admin/logout.php" class="nav-link">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a href="/public/index.php" class="nav-link">Home</a></li>
                    <li class="nav-item"><a href="/public/register.php?start=1" class="nav-link">Register</a></li>
                    <li class="nav-item"><a href="/public/login.php" class="nav-link">Login</a></li>
                    <li class="nav-item"><a href="/party/login.php" class="nav-link">Party Login</a></li>
                    <li class="nav-item"><a href="/admin/login.php" class="nav-link">Admin Login</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container py-4">
