<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="home-intro">
    <div class="home-intro-copy">
        <p class="home-eyebrow"><span></span> Candidate &amp; election services</p>
        <h1>Your next step in<br><span>public service.</span></h1>
        <p>Choose an application path or access election administration.</p>
    </div>
    <div class="home-intro-mark" aria-hidden="true">
        <svg viewBox="0 0 160 160" fill="none">
            <path d="M80 14 132 35v38c0 34-21 56-52 72C49 129 28 107 28 73V35l52-21Z" stroke="currentColor" stroke-width="2"/>
            <path d="m55 79 17 17 34-37" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="80" cy="80" r="73" stroke="currentColor" stroke-width="1" stroke-dasharray="3 7"/>
        </svg>
    </div>
</section>

<section class="home-tiles" aria-label="Election services">
    <a class="home-tile" href="<?= htmlspecialchars(appUrl('/public/login.php?flow=normal'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="home-tile-topline"><span class="home-tile-index">01</span><span class="home-tile-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.8 3.2 7.7 7.5 9.5 4.3-1.8 7.5-4.7 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/></svg>
        </span></span>
        <span class="home-tile-title">Normal Nomination</span>
        <span class="home-tile-description">Apply as an independent candidate.</span>
        <span class="home-tile-action">Start application <span aria-hidden="true">↗</span></span>
    </a>

    <a class="home-tile" href="<?= htmlspecialchars(appUrl('/public/login.php?flow=party'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="home-tile-topline"><span class="home-tile-index">02</span><span class="home-tile-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5V20"/><path d="M2 20h20M8 8h2m4 0h2M8 12h2m4 0h2M10 20v-4h4v4"/></svg>
        </span></span>
        <span class="home-tile-title">Through Party Nomination</span>
        <span class="home-tile-description">Apply for a recognized party ticket.</span>
        <span class="home-tile-action">Start application <span aria-hidden="true">↗</span></span>
    </a>

    <a class="home-tile home-tile-party" href="<?= htmlspecialchars(appUrl('/party/login.php'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="home-tile-topline"><span class="home-tile-index">03</span><span class="home-tile-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 3.5 7v5c0 4.2 3.5 7.2 8.5 9 5-1.8 8.5-4.8 8.5-9V7L12 3Z"/><path d="M8 12h8M12 8v8"/></svg>
        </span></span>
        <span class="home-tile-title">Party Administrator</span>
        <span class="home-tile-description">Review party nominations and manage ticket selection.</span>
        <span class="home-tile-action">Party administrator login <span aria-hidden="true">↗</span></span>
    </a>

    <a class="home-tile home-tile-admin" href="<?= htmlspecialchars(appUrl('/admin/login.php'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="home-tile-topline"><span class="home-tile-index">04</span><span class="home-tile-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.8 3.2 7.7 7.5 9.5 4.3-1.8 7.5-4.7 7.5-9.5V6L12 3Z"/><path d="M12 8v4m0 4h.01"/></svg>
        </span></span>
        <span class="home-tile-title">Election Administrator</span>
        <span class="home-tile-description">Manage elections and review nominations.</span>
        <span class="home-tile-action">Administrator login <span aria-hidden="true">↗</span></span>
    </a>

    <a class="home-tile home-tile-police" href="<?= htmlspecialchars(appUrl('/police/login.php'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="home-tile-topline"><span class="home-tile-index">05</span><span class="home-tile-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.8 3.2 7.7 7.5 9.5 4.3-1.8 7.5-4.7 7.5-9.5V6L12 3Z"/><path d="M8 11h8M9 15h6"/><path d="M9 8h6"/></svg>
        </span></span>
        <span class="home-tile-title">Police Station Portal</span>
        <span class="home-tile-description">Review nomination verification requests assigned to your station.</span>
        <span class="home-tile-action">Officer login <span aria-hidden="true">↗</span></span>
    </a>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
