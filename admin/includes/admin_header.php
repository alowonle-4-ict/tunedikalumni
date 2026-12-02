<?php
/**
 * TUNEDIK — Admin Panel Header & Sidebar
 * $pageTitle and $activeNav must be set by the including page.
 */
if (!defined('BASE_URL')) {
    require_once dirname(dirname(__DIR__)) . '/config/app.php';
}
requireAdmin();

$siteName = getSetting('site_name', 'TUNEDIK Alumni');
$logoFile = getSetting('logo');
$logoSrc  = $logoFile
    ? BASE_URL . '/assets/uploads/logo/' . htmlspecialchars($logoFile, ENT_QUOTES)
    : null;
$favSrc   = getSetting('favicon')
    ? BASE_URL . '/assets/uploads/favicon/' . htmlspecialchars(getSetting('favicon'), ENT_QUOTES)
    : BASE_URL . '/assets/img/favicon.png';

$adminName = $_SESSION['user_name'] ?? 'Admin';

$navItems = [
    ['href' => BASE_URL . '/admin/',                     'icon' => 'bi-speedometer2',               'label' => 'Dashboard',       'key' => 'dashboard'],
    ['href' => BASE_URL . '/admin/users.php',             'icon' => 'bi-people-fill',                'label' => 'Users',           'key' => 'users'],
    ['href' => BASE_URL . '/admin/bulk_upload_users.php', 'icon' => 'bi-file-earmark-spreadsheet',   'label' => 'Bulk Upload',     'key' => 'bulk_upload'],
    ['href' => BASE_URL . '/admin/payments.php',          'icon' => 'bi-cash-stack',                 'label' => 'Payments',        'key' => 'payments'],
    ['href' => BASE_URL . '/admin/donations.php',         'icon' => 'bi-heart-fill',                 'label' => 'Donations',       'key' => 'donations'],
    ['href' => BASE_URL . '/admin/committees.php',        'icon' => 'bi-people-fill',                'label' => 'Committees',      'key' => 'committees'],
    ['href' => BASE_URL . '/admin/announcements.php',     'icon' => 'bi-megaphone-fill',             'label' => 'Announcements',   'key' => 'announcements'],
    ['href' => BASE_URL . '/admin/broadcast.php',         'icon' => 'bi-broadcast',                  'label' => 'Broadcast',       'key' => 'broadcast'],
    ['href' => BASE_URL . '/admin/bulk_email.php',        'icon' => 'bi-envelope-fill',              'label' => 'Bulk Email',      'key' => 'bulk_email'],
    ['href' => BASE_URL . '/admin/events.php',            'icon' => 'bi-calendar-event-fill',        'label' => 'Events',          'key' => 'events'],
    ['href' => BASE_URL . '/admin/forum.php',             'icon' => 'bi-chat-dots-fill',             'label' => 'Forum',           'key' => 'forum'],
    ['href' => BASE_URL . '/admin/memberships.php',       'icon' => 'bi-award-fill',                 'label' => 'Memberships',     'key' => 'memberships'],
    ['href' => BASE_URL . '/admin/loans.php',               'icon' => 'bi-bank',                       'label' => 'Loans',           'key' => 'loans'],
    ['href' => BASE_URL . '/admin/clear_payment.php',     'icon' => 'bi-shield-check',               'label' => 'Clear Payment',   'key' => 'clear_payment'],
    ['href' => BASE_URL . '/admin/reports.php',           'icon' => 'bi-file-earmark-bar-graph-fill','label' => 'Reports',         'key' => 'reports'],
    ['href' => BASE_URL . '/admin/audit_log.php',         'icon' => 'bi-journal-text',               'label' => 'Audit Log',       'key' => 'audit_log'],
    ['href' => BASE_URL . '/nec/',                        'icon' => 'bi-ballot-fill',                'label' => 'Elections (NEC)', 'key' => ''],
    ['href' => BASE_URL . '/admin/settings.php',          'icon' => 'bi-gear-fill',                  'label' => 'Settings',        'key' => 'settings'],
    ['href' => BASE_URL . '/pages/dashboard.php',         'icon' => 'bi-person-circle',              'label' => 'My Account',      'key' => ''],
    ['href' => BASE_URL . '/pages/logout.php',            'icon' => 'bi-box-arrow-right',            'label' => 'Logout',          'key' => ''],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? 'Admin', ENT_QUOTES) ?> — Admin | <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <link rel="icon" href="<?= $favSrc ?>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>

<!-- ── Top Bar ───────────────────────────────────────────── -->
<nav class="navbar navbar-dark bg-primary-custom py-2 sticky-top">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= BASE_URL ?>/admin/">
      <?php if ($logoSrc): ?>
        <img src="<?= $logoSrc ?>" alt="Logo" height="28">
      <?php else: ?>
        <i class="bi bi-mortarboard-fill"></i>
      <?php endif; ?>
      <span class="d-none d-md-inline"><?= htmlspecialchars($siteName, ENT_QUOTES) ?></span>
      <span class="badge bg-warning text-dark ms-1 small">ADMIN</span>
    </a>
    <div class="d-flex align-items-center gap-2">
      <span class="text-white-50 small d-none d-md-inline">
        <i class="bi bi-person me-1"></i><?= htmlspecialchars($adminName, ENT_QUOTES) ?>
      </span>
      <a href="<?= BASE_URL ?>/pages/dashboard.php" class="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
        <i class="bi bi-person-circle"></i><span>My Account</span>
      </a>
      <a href="<?= BASE_URL ?>/pages/logout.php" class="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
        <i class="bi bi-box-arrow-right"></i><span>Logout</span>
      </a>
      <!-- Mobile: hamburger opens off-canvas sidebar -->
      <button class="btn btn-sm btn-outline-light d-md-none" type="button"
              data-bs-toggle="offcanvas" data-bs-target="#adminOffcanvas">
        <i class="bi bi-list fs-5"></i>
      </button>
    </div>
  </div>
</nav>

<!-- ── Mobile Off-Canvas Sidebar (outside wrapper) ───────── -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="adminOffcanvas"
     style="width:240px;background:var(--primary)">
  <div class="offcanvas-header border-bottom border-white border-opacity-25 pb-3">
    <span class="fw-bold text-white">Navigation</span>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body p-0">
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

<!-- ── Layout ────────────────────────────────────────────── -->
<div class="admin-wrapper">

  <!-- ── Sidebar ─────────────────────────────────────────── -->
  <nav class="admin-sidebar d-none d-md-block">
    <div class="admin-sidebar-inner">
      <div class="sidebar-header">Navigation</div>
      <ul class="nav flex-column py-1">
        <?php foreach ($navItems as $item): ?>
          <li class="nav-item">
            <a href="<?= $item['href'] ?>"
               class="nav-link <?= ($item['key'] !== '' && ($activeNav ?? '') === $item['key']) ? 'active' : '' ?>">
              <i class="bi <?= $item['icon'] ?>"></i>
              <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </nav>

  <!-- ── Main Content ────────────────────────────────────── -->
  <div class="admin-main">
