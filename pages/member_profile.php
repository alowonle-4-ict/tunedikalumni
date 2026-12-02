<?php
/**
 * Public member profile — linked from the QR code on the ID card.
 * No login required. Shows only public-safe fields.
 */
require_once dirname(__DIR__) . '/config/app.php';

$mid = trim($_GET['mid'] ?? '');

if ($mid === '') {
    http_response_code(404);
    die('Member not found.');
}

$db   = getDB();
$stmt = $db->prepare(
    "SELECT u.first_name, u.last_name, u.department, u.current_job_role,
            u.profile_picture, m.membership_id, m.status,
            m.membership_start_date, m.membership_expiry_date
     FROM memberships m
     JOIN users u ON u.id = m.user_id
     WHERE m.membership_id = :mid
     LIMIT 1"
);
$stmt->execute([':mid' => $mid]);
$row = $stmt->fetch();

if (!$row || $row['status'] !== 'active') {
    http_response_code(404);
    $pageTitle = 'Member Not Found';
} else {
    $pageTitle = htmlspecialchars($row['first_name'] . ' ' . $row['last_name'], ENT_QUOTES) . ' — Member Profile';
}

$siteName = getSetting('site_name', 'TUNEDIK Alumni');
$logoFile = getSetting('logo');
$logoSrc  = $logoFile
    ? BASE_URL . '/assets/uploads/logo/' . htmlspecialchars($logoFile, ENT_QUOTES)
    : null;

$cardWords   = explode(' ', trim($siteName));
$cardOrgName = implode(' ', array_slice($cardWords, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $pageTitle ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f0f4f8; min-height: 100vh; display: flex; flex-direction: column; }
    .profile-card { max-width: 420px; width: 100%; }
    .avatar-ring {
      width: 110px; height: 110px; border-radius: 50%;
      border: 4px solid #1a3a5c; object-fit: cover;
      object-position: center 5%; background: #dde3ec;
    }
    .badge-active { background: #d1fae5; color: #065f46; font-size: .72rem; border-radius: 20px; padding: 3px 12px; font-weight: 600; }
    .info-row { display: flex; align-items: flex-start; gap: 10px; padding: 10px 0; border-bottom: 1px solid #e8ecf0; }
    .info-row:last-child { border-bottom: none; }
    .info-icon { width: 32px; height: 32px; border-radius: 8px; background: #e8eef8; color: #1a3a5c;
                 display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 1rem; }
    .info-label { font-size: .7rem; color: #888; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 1px; }
    .info-value { font-size: .92rem; color: #1a1a2e; font-weight: 600; word-break: break-word; }
    .org-brand { font-size: .78rem; font-weight: 700; color: #1a3a5c; letter-spacing: .05em; }
    .verify-pill { background: #1a3a5c; color: #fff; font-size: .68rem; border-radius: 20px; padding: 4px 14px; letter-spacing: .06em; }
  </style>
</head>
<body>

  <!-- Top brand bar -->
  <div style="background:#1a3a5c; padding:10px 20px;" class="d-flex align-items-center gap-3">
    <?php if ($logoSrc): ?>
      <img src="<?= $logoSrc ?>" alt="Logo" style="height:36px;background:#fff;border-radius:5px;padding:3px 6px;object-fit:contain;">
    <?php else: ?>
      <i class="bi bi-mortarboard-fill text-white fs-4"></i>
    <?php endif; ?>
    <span class="text-white fw-bold" style="font-size:.85rem;letter-spacing:.06em;"><?= htmlspecialchars(strtoupper($cardOrgName), ENT_QUOTES) ?></span>
  </div>

  <main class="flex-grow-1 d-flex align-items-center justify-content-center py-5 px-3">

    <?php if (!$row || $row['status'] !== 'active'): ?>

      <div class="text-center">
        <i class="bi bi-person-x-fill text-secondary" style="font-size:4rem;"></i>
        <h5 class="mt-3 fw-bold text-secondary">Member Not Found</h5>
        <p class="text-muted small">This QR code is invalid or the membership is no longer active.</p>
      </div>

    <?php else:
      $avatarSrc = !empty($row['profile_picture'])
          ? BASE_URL . '/assets/uploads/avatars/' . htmlspecialchars($row['profile_picture'], ENT_QUOTES)
          : 'https://ui-avatars.com/api/?name=' . urlencode($row['first_name'] . '+' . $row['last_name']) . '&size=220&background=1a3a5c&color=fff&bold=true';
      $fullName  = htmlspecialchars($row['first_name'] . ' ' . $row['last_name'], ENT_QUOTES);
    ?>

      <div class="profile-card">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">

          <!-- Header strip -->
          <div style="background:linear-gradient(135deg,#1a3a5c,#0d2237);height:70px;position:relative;"></div>

          <!-- Avatar -->
          <div class="px-4" style="margin-top:-55px;">
            <img src="<?= $avatarSrc ?>" alt="<?= $fullName ?>" class="avatar-ring">
          </div>

          <div class="px-4 pb-4 pt-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <h5 class="fw-bold mb-0" style="color:#1a1a2e;"><?= $fullName ?></h5>
              <span class="badge-active">Active Member</span>
            </div>

            <?php if (!empty($row['current_job_role'])): ?>
              <p class="text-muted small mb-0 mt-1">
                <i class="bi bi-briefcase-fill me-1" style="color:#1a3a5c;"></i>
                <?= htmlspecialchars($row['current_job_role'], ENT_QUOTES) ?>
              </p>
            <?php endif; ?>

            <hr class="my-3">

            <!-- Info rows -->
            <div class="info-row">
              <div class="info-icon"><i class="bi bi-credit-card-fill"></i></div>
              <div>
                <div class="info-label">Membership ID</div>
                <div class="info-value" style="font-family:'Courier New',monospace;">
                  <?= htmlspecialchars($row['membership_id'], ENT_QUOTES) ?>
                </div>
              </div>
            </div>

            <?php if (!empty($row['department'])): ?>
            <div class="info-row">
              <div class="info-icon"><i class="bi bi-building-fill"></i></div>
              <div>
                <div class="info-label">Department</div>
                <div class="info-value"><?= htmlspecialchars($row['department'], ENT_QUOTES) ?></div>
              </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($row['current_job_role'])): ?>
            <div class="info-row">
              <div class="info-icon"><i class="bi bi-briefcase-fill"></i></div>
              <div>
                <div class="info-label">Job Role</div>
                <div class="info-value"><?= htmlspecialchars($row['current_job_role'], ENT_QUOTES) ?></div>
              </div>
            </div>
            <?php endif; ?>

            <div class="info-row">
              <div class="info-icon"><i class="bi bi-calendar-check-fill"></i></div>
              <div>
                <div class="info-label">Valid Period</div>
                <div class="info-value">
                  <?= date('M Y', strtotime($row['membership_start_date'])) ?>
                  &ndash;
                  <?= date('M Y', strtotime($row['membership_expiry_date'])) ?>
                </div>
              </div>
            </div>

            <!-- Verified footer -->
            <div class="text-center mt-4">
              <span class="verify-pill"><i class="bi bi-patch-check-fill me-1"></i>VERIFIED MEMBER</span>
              <p class="text-muted mt-2 mb-0" style="font-size:.65rem;">
                This profile is auto-generated from the <?= htmlspecialchars($siteName, ENT_QUOTES) ?> database.
              </p>
            </div>
          </div><!-- /card body -->
        </div><!-- /card -->
      </div>

    <?php endif; ?>

  </main>

  <footer class="text-center py-3 text-muted" style="font-size:.7rem;">
    &copy; <?= date('Y') ?> <?= htmlspecialchars($siteName, ENT_QUOTES) ?>. All rights reserved.
  </footer>

</body>
</html>
