<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="hero">
    <div class="row align-items-center">
        <div class="col-lg-7">
            <div class="display-6 fw-bold mb-3">Online Election Nomination & Party Ticket Management</div>
            <p class="lead mb-4">A secure demonstration platform for independent and party-based nominations with simulated verification, ticket selection and final publication.</p>
            <div class="d-flex gap-3 flex-wrap">
                <a href="/public/register.php" class="btn btn-light btn-lg">Register as Candidate</a>
                <a href="/public/login.php" class="btn btn-outline-light btn-lg">Candidate Login</a>
            </div>
        </div>
        <div class="col-lg-5 text-center">
            <div class="card p-4 bg-white text-dark">
                <h5 class="mb-3">Demo access</h5>
                <p class="mb-1"><strong>Candidate:</strong> user01@example.com / Candidate@123</p>
                <p class="mb-1"><strong>Party Admin:</strong> tdpadmin / Party@123</p>
                <p class="mb-0"><strong>System Admin:</strong> admin / Admin@123</p>
            </div>
        </div>
    </div>
</div>

<div class="row mt-4 g-4">
    <div class="col-md-4">
        <div class="card h-100 p-3">
            <h5>Public portal</h5>
            <p>View elections, register candidates, submit nominations and track verification status.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 p-3">
            <h5>Party administrator portal</h5>
            <p>Review candidate requests, filter by area and position, select a ticket candidate or reject a request.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 p-3">
            <h5>Election administration</h5>
            <p>Manage parties, symbols, nomination approvals and final publication of the nomination list.</p>
        </div>
    </div>
</div>

<div class="mt-5">
    <h3 class="section-title">Quick links</h3>
    <div class="row g-3">
        <div class="col-md-3"><a href="/public/register.php" class="btn btn-outline-primary w-100">Candidate Registration</a></div>
        <div class="col-md-3"><a href="/public/login.php" class="btn btn-outline-primary w-100">Candidate Login</a></div>
        <div class="col-md-3"><a href="/party/login.php" class="btn btn-outline-primary w-100">Party Administrator</a></div>
        <div class="col-md-3"><a href="/admin/login.php" class="btn btn-outline-primary w-100">Election Admin</a></div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
