<?php
/**
 * TUNEDIK — Financial Secretary Panel Header
 */
if (!defined('BASE_URL')) {
    require_once dirname(dirname(__DIR__)) . '/config/app.php';
}
requireFinancialOrAdmin();

$siteName  = getSetting('site_name', 'TUNEDIK Alumni');
$adminName = $_SESSION['user_name'] ?? '';

$navItems = [
    ['href' => BASE_URL . '/financial/',             'icon' => 'bi-speedometer2',  'label' => 'Dashboard', 'key' => 'dashboard'],
    ['href' => BASE_URL . '/financial/payments.php',      'icon' => 'bi-cash-stack',    'label' => 'Payments',       'key' => 'payments'],
    ['href' => BASE_URL . '/financial/clear_payment.php', 'icon' => 'bi-shield-check', 'label' => 'Clear Payment',  'key' => 'clear_payment'],
    ['href' => BASE_URL . '/financial/report.php',        'icon' => 'bi-bar-chart-fill','label' => 'Reports',       'key' => 'report'],
    ['href' => BASE_URL . '/pages/dashboard.php',    'icon' => 'bi-person-circle', 'label' => 'My Account','key' => ''],
    ['href' => BASE_URL . '/pages/logout.php',       'icon' => 'bi-box-arrow-right','label' => 'Logout',   'key' => ''],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? 'Finance', ENT_QUOTES) ?> — Finance | <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-dark py-2 sticky-top" style="background:linear-gradient(135deg,#145a32,#1e8449)">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/financial/">
      <i class="bi bi-bar-chart-fill me-2"></i><?= htmlspecialchars($siteName, ENT_QUOTES) ?>
      <span class="badge bg-success ms-1 small">FINANCE</span>
    </a>
    <div class="d-flex align-items-center gap-3">
      <span class="text-white-50 small d-none d-md-inline"><i class="bi bi-person me-1"></i><?= htmlspecialchars($adminName, ENT_QUOTES) ?></span>
      <a href="<?= BASE_URL ?>/pages/logout.php" class="btn btn-sm btn-outline-light">
        <i class="bi bi-box-arrow-right me-1"></i>Logout
      </a>
    </div>
  </div>
</nav>

<div class="admin-wrapper">
  <nav class="admin-sidebar d-none d-md-block" style="background:#145a32">
    <div class="admin-sidebar-inner">
      <div class="sidebar-header">Finance Panel</div>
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

  <div class="d-md-none w-100 px-3 py-2" style="background:#145a32;overflow-x:auto">
    <div class="d-flex gap-1 flex-nowrap">
      <?php foreach ($navItems as $item): ?>
        <a href="<?= $item['href'] ?>" class="btn btn-sm btn-outline-light text-nowrap">
          <i class="bi <?= $item['icon'] ?>"></i>
          <span class="d-none d-sm-inline ms-1"><?= $item['label'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="admin-main">
