<?php
/**
 * TUNEDIK — Public Header
 * Variables expected from including page:
 *   $pageTitle  (string)
 *   $bodyClass  (optional string)
 */
if (!defined('BASE_URL')) {
    require_once dirname(__DIR__) . '/config/app.php';
}

$siteName  = getSetting('site_name', 'TUNEDIK Alumni');
$logoFile  = getSetting('logo');
$favicon   = getSetting('favicon');
$fbUrl     = getSetting('facebook_url');
$twUrl     = getSetting('twitter_url');
$igUrl     = getSetting('instagram_url');
$liUrl     = getSetting('linkedin_url');
$waNum     = getSetting('whatsapp_number');

$loggedIn  = isLoggedIn();
$role      = currentRole();
$userName  = $_SESSION['user_name'] ?? '';
$unreadNotif = $loggedIn ? getUnreadNotificationCount((int)($_SESSION['user_id'] ?? 0)) : 0;

$logoSrc   = $logoFile
    ? BASE_URL . '/assets/uploads/logo/' . htmlspecialchars($logoFile, ENT_QUOTES)
    : null;
$favSrc    = $favicon
    ? BASE_URL . '/assets/uploads/favicon/' . htmlspecialchars($favicon, ENT_QUOTES)
    : BASE_URL . '/assets/img/favicon.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle ?? $siteName, ENT_QUOTES) ?> — <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <link rel="icon" href="<?= $favSrc ?>">
  <!-- Bootstrap 5 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <!-- Custom CSS -->
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="<?= htmlspecialchars($bodyClass ?? '', ENT_QUOTES) ?>">

<!-- ── Navigation ──────────────────────────────────────────── -->
<nav class="navbar navbar-expand-lg navbar-dark bg-primary-custom shadow-sm sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= BASE_URL ?>/">
      <?php if ($logoSrc): ?>
        <img src="<?= $logoSrc ?>" alt="Logo" height="36">
      <?php else: ?>
        <i class="bi bi-mortarboard-fill fs-4"></i>
      <?php endif; ?>
      <?= htmlspecialchars($siteName, ENT_QUOTES) ?>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/">Home</a></li>

        <?php if ($loggedIn): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/dashboard.php">Dashboard</a></li>
          <?php if ($role === 'admin'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/">Admin Panel</a></li>
          <?php elseif ($role === 'financial_secretary'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/financial/">Finance</a></li>
          <?php elseif ($role === 'nec_member'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/nec/">NEC Panel</a></li>
          <?php endif; ?>

          <!-- Notifications Bell -->
          <li class="nav-item dropdown">
            <a class="nav-link position-relative" href="#" data-bs-toggle="dropdown" id="notifBell">
              <i class="bi bi-bell-fill"></i>
              <span id="notifBadge"
                    class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
                    style="font-size:.6rem;<?= $unreadNotif > 0 ? '' : 'display:none' ?>">
                <?= $unreadNotif > 9 ? '9+' : $unreadNotif ?>
              </span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end" style="min-width:320px;max-height:400px;overflow-y:auto" id="notifDropdown">
              <li class="px-3 py-2 d-flex justify-content-between align-items-center border-bottom">
                <span class="fw-semibold small">Notifications</span>
                <?php if ($unreadNotif > 0): ?>
                  <a href="<?= BASE_URL ?>/api/mark_notifications_read.php" class="small text-primary">Mark all read</a>
                <?php endif; ?>
              </li>
              <?php
                $notifs = getRecentNotifications((int)$_SESSION['user_id'], 8);
                $notifIcons = ['info' => 'bi-info-circle text-primary', 'success' => 'bi-check-circle text-success', 'warning' => 'bi-exclamation-triangle text-warning', 'danger' => 'bi-x-circle text-danger'];
              ?>
              <?php if (empty($notifs)): ?>
                <li class="px-3 py-4 text-center text-muted small">
                  <i class="bi bi-bell-slash d-block fs-3 mb-2"></i>No notifications
                </li>
              <?php else: ?>
                <?php foreach ($notifs as $n): ?>
                  <li>
                    <a href="<?= $n['link'] ? htmlspecialchars($n['link'], ENT_QUOTES) : '#' ?>"
                       class="dropdown-item py-2 <?= !$n['is_read'] ? 'bg-light' : '' ?>">
                      <div class="d-flex gap-2 align-items-start">
                        <i class="bi <?= $notifIcons[$n['type']] ?? 'bi-bell text-secondary' ?> mt-1 flex-shrink-0"></i>
                        <div>
                          <div class="small fw-semibold"><?= htmlspecialchars($n['title'], ENT_QUOTES) ?></div>
                          <?php if ($n['message']): ?>
                            <div class="text-muted" style="font-size:.75rem"><?= htmlspecialchars(mb_substr($n['message'], 0, 80), ENT_QUOTES) ?></div>
                          <?php endif; ?>
                          <div class="text-muted" style="font-size:.7rem"><?= date('d M, H:i', strtotime($n['created_at'])) ?></div>
                        </div>
                      </div>
                    </a>
                  </li>
                <?php endforeach; ?>
              <?php endif; ?>
            </ul>
          </li>

          <!-- User account — opens offcanvas sidebar -->
          <?php $__navUser = currentUser(); ?>
          <li class="nav-item">
            <a class="nav-link d-flex align-items-center gap-2" href="#" data-bs-toggle="offcanvas" data-bs-target="#userSidebar">
              <img src="<?= htmlspecialchars(userAvatarUrl($__navUser), ENT_QUOTES) ?>"
                   alt="" style="width:28px;height:28px;object-fit:cover;border-radius:50%;border:2px solid rgba(255,255,255,.5)">
              <span class="d-none d-lg-inline"><?= htmlspecialchars($userName, ENT_QUOTES) ?></span>
            </a>
          </li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/login.php">Login</a></li>
          <li class="nav-item">
            <a class="btn btn-warning btn-sm ms-lg-2 fw-semibold" href="<?= BASE_URL ?>/pages/register.php">Register</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<?php if ($loggedIn):
  $sidebarUser   = $__navUser;
  $sidebarAvatar = userAvatarUrl($sidebarUser);
  $presenceRole = match($role) {
      'admin'               => 'Administrator',
      'financial_secretary' => 'Financial Secretary',
      'nec_member'          => 'NEC Member',
      default               => 'Member',
  };
?>
<!-- ── User Account Offcanvas Sidebar ───────────────────────── -->
<div class="offcanvas offcanvas-end" id="userSidebar" tabindex="-1" style="max-width:300px">
  <div class="offcanvas-header text-white" style="background:linear-gradient(135deg,#0d3b6e,#1a5e9e)">
    <div class="d-flex align-items-center gap-3 w-100">
      <img src="<?= htmlspecialchars($sidebarAvatar, ENT_QUOTES) ?>"
           alt="Avatar"
           style="width:52px;height:52px;object-fit:cover;border-radius:50%;border:3px solid rgba(255,255,255,.4)">
      <div class="flex-grow-1 overflow-hidden">
        <div class="fw-bold text-truncate"><?= htmlspecialchars($userName, ENT_QUOTES) ?></div>
        <div style="font-size:.75rem;opacity:.8"><?= htmlspecialchars($sidebarUser['email'] ?? '', ENT_QUOTES) ?></div>
        <span class="badge mt-1" style="background:rgba(255,255,255,.25);font-size:.7rem"><?= $presenceRole ?></span>
      </div>
    </div>
    <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body p-0">
    <nav class="list-group list-group-flush">
      <a href="<?= BASE_URL ?>/pages/dashboard.php"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-speedometer2 text-primary fs-5"></i>
        <div><div class="fw-semibold small">Dashboard</div><div class="text-muted" style="font-size:.75rem">Your overview</div></div>
      </a>
      <a href="<?= BASE_URL ?>/pages/profile.php"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-person-fill text-success fs-5"></i>
        <div><div class="fw-semibold small">My Profile</div><div class="text-muted" style="font-size:.75rem">Edit your details</div></div>
      </a>
      <a href="<?= BASE_URL ?>/pages/id_card.php"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-person-badge-fill text-info fs-5"></i>
        <div><div class="fw-semibold small">My ID Card</div><div class="text-muted" style="font-size:.75rem">Print or download</div></div>
      </a>
      <a href="<?= BASE_URL ?>/pages/directory.php"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-people-fill text-secondary fs-5"></i>
        <div><div class="fw-semibold small">Member Directory</div><div class="text-muted" style="font-size:.75rem">Find fellow alumni</div></div>
      </a>
      <?php if ($role === 'admin'): ?>
      <a href="<?= BASE_URL ?>/admin/"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-shield-fill-check text-warning fs-5"></i>
        <div><div class="fw-semibold small">Admin Panel</div><div class="text-muted" style="font-size:.75rem">Manage the platform</div></div>
      </a>
      <?php elseif ($role === 'financial_secretary'): ?>
      <a href="<?= BASE_URL ?>/financial/"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-cash-coin text-warning fs-5"></i>
        <div><div class="fw-semibold small">Finance Panel</div><div class="text-muted" style="font-size:.75rem">Manage payments</div></div>
      </a>
      <?php elseif ($role === 'nec_member'): ?>
      <a href="<?= BASE_URL ?>/nec/"
         class="list-group-item list-group-item-action d-flex align-items-center gap-3 px-4 py-3">
        <i class="bi bi-award-fill text-warning fs-5"></i>
        <div><div class="fw-semibold small">NEC Panel</div><div class="text-muted" style="font-size:.75rem">Executive dashboard</div></div>
      </a>
      <?php endif; ?>
    </nav>

    <div class="px-4 py-3 border-top mt-auto">
      <a href="<?= BASE_URL ?>/pages/logout.php"
         class="btn btn-outline-danger w-100 d-flex align-items-center justify-content-center gap-2">
        <i class="bi bi-box-arrow-right"></i> Sign Out
      </a>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ── Main Content ────────────────────────────────────────── -->
<main>
