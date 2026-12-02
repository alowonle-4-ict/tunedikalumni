<?php
/**
 * TUNEDIK — NEC (National Electoral Commission) Panel Header
 */
if (!defined('BASE_URL')) {
    require_once dirname(dirname(__DIR__)) . '/config/app.php';
}
requireNecOrAdmin();
require_once ROOT_PATH . '/includes/election_functions.php';

$siteName  = getSetting('site_name', 'TUNEDIK Alumni');
$adminName = $_SESSION['user_name'] ?? '';

$navItems = [
    ['href' => BASE_URL . '/nec/',                  'icon' => 'bi-speedometer2',      'label' => 'Dashboard',     'key' => 'dashboard'],
    ['href' => BASE_URL . '/nec/positions.php',     'icon' => 'bi-list-columns-reverse','label' => 'Positions',   'key' => 'positions'],
    ['href' => BASE_URL . '/nec/applications.php',  'icon' => 'bi-person-check-fill', 'label' => 'Applications',  'key' => 'applications'],
    ['href' => BASE_URL . '/nec/results.php',       'icon' => 'bi-bar-chart-fill',    'label' => 'Results',       'key' => 'results'],
    ['href' => BASE_URL . '/pages/dashboard.php',   'icon' => 'bi-person-circle',     'label' => 'My Account',    'key' => ''],
    ['href' => BASE_URL . '/pages/logout.php',      'icon' => 'bi-box-arrow-right',   'label' => 'Logout',        'key' => ''],
];

if (($_SESSION['role'] ?? '') === 'admin') {
    array_splice($navItems, -2, 0, [[
        'href'  => BASE_URL . '/admin/',
        'icon'  => 'bi-shield-fill-check',
        'label' => 'Admin Panel',
        'key'   => '',
    ]]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? 'NEC Panel', ENT_QUOTES) ?> — NEC | <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-dark py-2 sticky-top" style="background:linear-gradient(135deg,#1a237e,#283593)">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/nec/">
      <i class="bi bi-ballot-fill me-2"></i><?= htmlspecialchars($siteName, ENT_QUOTES) ?>
      <span class="badge bg-warning text-dark ms-1 small">NEC</span>
    </a>
    <div class="d-flex align-items-center gap-2">
      <span class="text-white-50 small d-none d-md-inline">
        <i class="bi bi-person me-1"></i><?= htmlspecialchars($adminName, ENT_QUOTES) ?>
      </span>
      <a href="<?= BASE_URL ?>/pages/logout.php" class="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
        <i class="bi bi-box-arrow-right"></i><span>Logout</span>
      </a>
      <!-- Mobile hamburger -->
      <button class="btn btn-sm btn-outline-light d-md-none" type="button"
              data-bs-toggle="offcanvas" data-bs-target="#necOffcanvas">
        <i class="bi bi-list fs-5"></i>
      </button>
    </div>
  </div>
</nav>

<!-- ── Mobile Off-Canvas Sidebar (outside wrapper) ───────── -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="necOffcanvas" style="width:240px">
  <div class="offcanvas-header border-bottom border-white border-opacity-25"
       style="background:#1a237e;color:#fff">
    <div>
      <div class="fw-bold"><?= htmlspecialchars($siteName, ENT_QUOTES) ?></div>
      <div style="font-size:.72rem;opacity:.7"><?= htmlspecialchars($adminName, ENT_QUOTES) ?></div>
    </div>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body p-0" style="background:#1a237e">
    <ul class="nav flex-column py-2">
      <?php foreach ($navItems as $item): ?>
        <li class="nav-item">
          <a href="<?= $item['href'] ?>"
             class="nav-link text-white px-3 py-2 <?= ($item['key'] !== '' && ($activeNav ?? '') === $item['key']) ? 'fw-bold bg-white bg-opacity-25 rounded mx-2' : '' ?>"
             style="font-size:.9rem">
            <i class="bi <?= $item['icon'] ?> me-2"></i>
            <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="admin-wrapper">
  <nav class="admin-sidebar d-none d-md-block" style="background:#1a237e">
    <div class="admin-sidebar-inner">
      <div class="sidebar-header">Electoral Commission</div>
      <ul class="nav flex-column py-1">
        <?php foreach ($navItems as $item): ?>
          <li class="nav-item">
            <a href="<?= $item['href'] ?>" class="nav-link <?= ($item['key'] !== '' && ($activeNav ?? '') === $item['key']) ? 'active' : '' ?>">
              <i class="bi <?= $item['icon'] ?>"></i> <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </nav>

  <div class="admin-main">
