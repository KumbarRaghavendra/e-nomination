<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/functions.php';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$appBasePath = appBasePath();
$relativeRequestPath = substr((string) $requestPath, strlen($appBasePath));
$isPolicePortal = str_starts_with($relativeRequestPath, '/police/');
$isPartyPortal = str_starts_with($relativeRequestPath, '/party/');
$isAdminPortal = str_starts_with($relativeRequestPath, '/admin/');
$isHomePage = in_array($relativeRequestPath, ['/', '/index.php', '/public/index.php'], true);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Election Nomination</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars(appUrl('/assets/css/styles.css?v=7'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body<?= $isPolicePortal ? ' class="police-portal"' : ($isHomePage ? ' class="home-page"' : '') ?> data-app-base="<?= htmlspecialchars($appBasePath, ENT_QUOTES, 'UTF-8') ?>">
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm<?= $isHomePage ? ' home-navbar' : '' ?>">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= htmlspecialchars(appUrl($isPolicePortal ? '/police/dashboard.php' : ($isPartyPortal ? '/party/' : ($isAdminPortal ? '/admin/dashboard.php' : '/'))), ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($isPolicePortal): ?>
                <img class="police-brand-emblem" src="<?= htmlspecialchars(appUrl('/assets/img/ap-police-emblems.png'), ENT_QUOTES, 'UTF-8') ?>" alt="">
                AP Police Verification
            <?php else: ?>
                <span class="brand-mark" aria-hidden="true">E</span>
                <?= $isPartyPortal ? 'Party Administration' : ($isAdminPortal ? 'Election Administration' : 'Election Nomination') ?>
            <?php endif; ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <?php if ($isPolicePortal && currentPoliceOfficer()): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/police/dashboard.php')) ?>" class="nav-link">Review queue</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/police/logout.php')) ?>" class="nav-link">Logout</a></li>
                <?php elseif ($isPolicePortal): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/')) ?>" class="nav-link">Home</a></li>
                <?php elseif ($isPartyPortal && currentPartyAdmin()): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/party/dashboard.php')) ?>" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/party/nominations.php')) ?>" class="nav-link">Nomination requests</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/party/logout.php')) ?>" class="nav-link">Logout</a></li>
                <?php elseif ($isPartyPortal): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/party/login.php')) ?>" class="nav-link">Party login</a></li>
                <?php elseif ($isAdminPortal && currentAdmin()): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/dashboard.php')) ?>" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/elections.php')) ?>" class="nav-link">Elections</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/nominations.php')) ?>" class="nav-link">Nominations</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/police_stations.php')) ?>" class="nav-link">Police stations</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/party_admins.php')) ?>" class="nav-link">Party admins</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/serial_numbers.php')) ?>" class="nav-link">Serial numbers</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/admin/logout.php')) ?>" class="nav-link">Logout</a></li>
                <?php elseif ($isAdminPortal): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/')) ?>" class="nav-link">Home</a></li>
                <?php elseif (currentUser()): ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/dashboard.php')) ?>" class="nav-link">Dashboard</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/new_nomination.php')) ?>" class="nav-link">New Nomination</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/tracking.php')) ?>" class="nav-link">Track Status</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/final_list.php')) ?>" class="nav-link">Final List</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/logout.php')) ?>" class="nav-link">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/index.php')) ?>" class="nav-link">Home</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/register.php?flow=normal')) ?>" class="nav-link">Candidate registration</a></li>
                    <li class="nav-item"><a href="<?= htmlspecialchars(appUrl('/public/login.php?flow=normal')) ?>" class="nav-link">Candidate login</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container py-4">
