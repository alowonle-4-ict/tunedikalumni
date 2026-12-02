<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
ensureDuesSchema();

$user       = currentUser();
$userId     = (int)$user['id'];

// Auto-expire check
checkAndExpireMembership($userId);

$membership = getUserMembership($userId);
$payment    = getUserLatestPayment($userId);
$firstName  = htmlspecialchars($user['first_name'], ENT_QUOTES);

// Days remaining
$daysLeft = 0;
if ($membership && $membership['status'] === 'active') {
    $daysLeft = daysRemaining($membership['membership_expiry_date']);
}

// Election data
require_once ROOT_PATH . '/includes/election_functions.php';
$allElectionPositions = getAllPositions();
$electionAlerts = []; // positions needing attention (vote open, apply open)
foreach ($allElectionPositions as $ep) {
    $es = electionState($ep);
    if ($es === 'voting_open' && !hasVoted($userId, (int)$ep['id'])) {
        $electionAlerts[] = ['type' => 'vote', 'pos' => $ep];
    } elseif ($es === 'applications_open') {
        $myApp = userAppliedToPosition($userId, (int)$ep['id']);
        if (!$myApp) {
            $electionAlerts[] = ['type' => 'apply', 'pos' => $ep];
        }
    }
}
// Member's own applications
$myAppsStmt = getDB()->prepare(
    'SELECT ea.*, ep.title AS position_title, ea.status, ea.created_at
     FROM election_applications ea
     JOIN election_positions ep ON ep.id = ea.position_id
     WHERE ea.user_id = :uid ORDER BY ea.created_at DESC LIMIT 5'
);
$myAppsStmt->execute([':uid' => $userId]);
$myElectionApps = $myAppsStmt->fetchAll();

// Member's donation history (matched by email)
$donStmt = getDB()->prepare(
    'SELECT dp.amount, dp.status, dp.message, dp.is_anonymous, dp.created_at,
            dc.title, dc.slug, dc.target_amount,
            COALESCE(ds.raised,0) AS raised,
            bu.first_name AS benef_first, bu.last_name AS benef_last,
            dc.beneficiary_name
     FROM donation_payments dp
     JOIN donation_campaigns dc ON dc.id = dp.campaign_id
     LEFT JOIN users bu ON bu.id = dc.beneficiary_user_id
     LEFT JOIN (
         SELECT campaign_id, SUM(amount) AS raised
         FROM donation_payments WHERE status = "success"
         GROUP BY campaign_id
     ) ds ON ds.campaign_id = dc.id
     WHERE dp.donor_email = :email
     ORDER BY dp.created_at DESC
     LIMIT 10'
);
$donStmt->execute([':email' => $user['email']]);
$myDonations = $donStmt->fetchAll();

$pageTitle       = 'My Dashboard';
$constitutionPdf = getSetting('constitution_pdf');
$waGroupLink     = !empty($user['is_demo']) ? '' : getSetting('whatsapp_group_link');
$completeness    = profileCompleteness($user);

// Handle 2FA disable (email-OTP 2FA has been retired — the only way to enable 2FA now is the authenticator app)
$dashAction = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : '';

if ($dashAction === 'toggle_2fa') {
    verifyCsrf();
    if (!empty($user['two_fa_enabled'])) {
        getDB()->prepare('UPDATE users SET two_fa_enabled = 0, totp_secret = NULL WHERE id = :id')
               ->execute([':id' => $userId]);
        unset($_SESSION['totp_pending_secret']);
        setFlash('success', '2FA disabled.');
    }
    redirect(BASE_URL . '/pages/dashboard.php');
}

// Handle authenticator-app (TOTP) setup confirmation
if ($dashAction === 'confirm_totp_setup') {
    verifyCsrf();
    $pendingSecret = $_SESSION['totp_pending_secret'] ?? '';
    $totpCode      = trim($_POST['totp_code'] ?? '');
    if ($pendingSecret && verifyTotpCode($pendingSecret, $totpCode)) {
        getDB()->prepare('UPDATE users SET two_fa_enabled = 1, totp_secret = :s WHERE id = :id')
               ->execute([':s' => $pendingSecret, ':id' => $userId]);
        unset($_SESSION['totp_pending_secret']);
        setFlash('success', 'Authenticator app linked. Two-factor authentication is now active.');
    } else {
        setFlash('danger', 'Invalid code. Make sure your device\'s clock is correct and try again.');
    }
    redirect(BASE_URL . '/pages/dashboard.php');
}

// Prepare a pending TOTP secret for the setup modal (only relevant while 2FA isn't already on)
$totpPendingSecret = '';
$totpSetupUri       = '';
if (empty($user['two_fa_enabled'])) {
    if (empty($_SESSION['totp_pending_secret'])) {
        $_SESSION['totp_pending_secret'] = generateTotpSecret();
    }
    $totpPendingSecret = $_SESSION['totp_pending_secret'];
    $totpSetupUri       = getTotpUri($totpPendingSecret, $user['email'], getSetting('site_name', 'TUNEDIK Alumni'));
}

require_once ROOT_PATH . '/includes/header.php';
?>

<style>
/* ── Dashboard layout ─────────────────────────────────────── */
.dash-layout{display:flex;align-items:flex-start}

/* ── Sidebar — desktop & tablet (≥768px) ─────────────────── */
.dash-sidebar{
  width:210px;flex-shrink:0;
  position:sticky;top:56px;
  height:calc(100vh - 56px);overflow-y:auto;overflow-x:hidden;
  background:#fff;border-right:1px solid #e9ecef;
  padding:1rem 0;
}
.dash-sidenav{display:flex;flex-direction:column;gap:3px;padding:0 10px}
.dash-sidelink{
  display:flex;align-items:center;gap:11px;
  padding:9px 11px;border-radius:10px;
  text-decoration:none;color:#444;
  font-size:.84rem;font-weight:500;
  transition:background .15s;white-space:nowrap;
}
.dash-sidelink:hover{background:#f4f6f8;color:#222}
.dash-sidelink.active{background:#e8f0fe;color:#1a73e8}
.dash-sideicon{
  width:34px;height:34px;border-radius:9px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;font-size:.95rem;
}
.dash-sidebar-divider{height:1px;background:#f0f2f5;margin:8px 10px}
.dash-content{flex:1;min-width:0;padding:1.5rem}

/* Loading spinner */
.dash-page-loading{display:flex;justify-content:center;align-items:center;min-height:240px}

/* ── Mobile (< 768px) — off-canvas sidebar ───────────────── */
@media(max-width:767.98px){
  .dash-layout{flex-direction:column}
  .dash-sidebar{display:none}
  .dash-content{padding:.85rem}
}

/* Off-canvas nav */
#dashOffcanvas{width:260px}
.dash-oc-nav{padding:8px 10px;display:flex;flex-direction:column;gap:3px}
.dash-oc-link{
  display:flex;align-items:center;gap:11px;
  padding:10px 12px;border-radius:10px;
  text-decoration:none;color:#444;
  font-size:.88rem;font-weight:500;
  transition:background .15s;
}
.dash-oc-link:hover,.dash-oc-link.active{background:#e8f0fe;color:#1a73e8}
.dash-oc-icon{
  width:34px;height:34px;border-radius:9px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;font-size:.95rem;
}
.dash-oc-divider{height:1px;background:#f0f2f5;margin:6px 10px}

/* Sticky mobile top bar */
.dash-mobile-topbar{
  display:flex;align-items:center;gap:10px;
  padding:8px 12px;background:#fff;
  border-bottom:1px solid #e9ecef;
  position:sticky;top:56px;z-index:99;
}
</style>

<!-- ── Off-canvas sidebar (mobile) ────────────────────────── -->
<div class="offcanvas offcanvas-start d-md-none" tabindex="-1" id="dashOffcanvas">
  <div class="offcanvas-header" style="background:var(--primary,#1a73e8);color:#fff">
    <div class="d-flex align-items-center gap-2">
      <img src="<?= htmlspecialchars(userAvatarUrl($user), ENT_QUOTES) ?>"
           style="width:36px;height:36px;object-fit:cover;border-radius:50%;border:2px solid rgba(255,255,255,.5)" alt="">
      <div>
        <div class="fw-semibold small"><?= $firstName ?></div>
        <?php if ($membership && $membership['status'] === 'active'): ?>
          <div style="font-size:.68rem;opacity:.8">Active Member</div>
        <?php endif; ?>
      </div>
    </div>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body p-0 overflow-y-auto">
    <nav class="dash-oc-nav mt-1">

      <a href="<?= BASE_URL ?>/pages/profile.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e8f0fe;color:#1a73e8"><i class="bi bi-person-fill"></i></span>
        Profile
      </a>

      <?php if ($membership && $membership['status'] === 'active'): ?>
      <a href="<?= BASE_URL ?>/pages/id_card.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e6f4ea;color:#1e8e3e"><i class="bi bi-person-badge-fill"></i></span>
        ID Card
      </a>
      <?php else: ?>
      <a href="<?= BASE_URL ?>/pages/payment.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#fff3e0;color:#f57c00"><i class="bi bi-credit-card-fill"></i></span>
        Pay Dues
      </a>
      <?php endif; ?>

      <a href="<?= BASE_URL ?>/pages/announcements.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#fff8e1;color:#f9a825"><i class="bi bi-megaphone-fill"></i></span>
        Notices
      </a>

      <a href="<?= BASE_URL ?>/pages/events.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#fce4ec;color:#d81b60"><i class="bi bi-calendar-event-fill"></i></span>
        Events
      </a>

      <a href="<?= BASE_URL ?>/pages/elections.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#ede7f6;color:#6200ea"><i class="bi bi-ballot-fill"></i></span>
        Elections
        <?php if (!empty($electionAlerts)): ?>
          <span class="badge bg-danger ms-auto" style="font-size:.65rem"><?= count($electionAlerts) ?></span>
        <?php endif; ?>
      </a>

      <a href="<?= BASE_URL ?>/pages/committees.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e0f7fa;color:#00838f"><i class="bi bi-people-fill"></i></span>
        Committees
      </a>

      <div class="dash-oc-divider"></div>

      <a href="<?= BASE_URL ?>/pages/directory.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e8f5e9;color:#2e7d32"><i class="bi bi-person-lines-fill"></i></span>
        Directory
      </a>

      <a href="<?= BASE_URL ?>/pages/forum.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e3f2fd;color:#1565c0"><i class="bi bi-chat-dots-fill"></i></span>
        Forum
      </a>

      <a href="<?= BASE_URL ?>/pages/donations.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#fce4ec;color:#c62828"><i class="bi bi-heart-fill"></i></span>
        Donate
      </a>

      <a href="<?= BASE_URL ?>/pages/payments.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e8f5e9;color:#1b5e20"><i class="bi bi-receipt-cutoff"></i></span>
        Receipts
      </a>

      <?php if ($membership && $membership['status'] === 'active'): ?>
      <a href="<?= BASE_URL ?>/pages/my_loans.php" class="dash-oc-link">
        <span class="dash-oc-icon" style="background:#e8eaf6;color:#3949ab"><i class="bi bi-bank"></i></span>
        Loans
      </a>
      <?php endif; ?>

    </nav>
  </div>
</div>

<!-- ── Mobile top bar (hamburger + user name) ─────────────── -->
<div class="dash-mobile-topbar d-md-none">
  <button class="btn btn-sm btn-outline-secondary" type="button"
          data-bs-toggle="offcanvas" data-bs-target="#dashOffcanvas">
    <i class="bi bi-list fs-5"></i>
  </button>
  <img src="<?= htmlspecialchars(userAvatarUrl($user), ENT_QUOTES) ?>"
       style="width:30px;height:30px;object-fit:cover;border-radius:50%" alt="">
  <span class="fw-semibold small"><?= $firstName ?></span>
  <?php if ($membership && $membership['status'] === 'active'): ?>
    <span class="badge bg-success ms-auto" style="font-size:.65rem">Active</span>
  <?php endif; ?>
</div>

<div class="dash-layout">

  <!-- ── Left Sidebar ──────────────────────────────────────── -->
  <aside class="dash-sidebar" id="dashSidebar">

    <!-- Sidebar profile block — hidden on mobile (shows on md+) -->
    <div class="px-3 pb-3 d-none d-md-block text-center dash-sidebar-profile">
      <img src="<?= htmlspecialchars(userAvatarUrl($user), ENT_QUOTES) ?>"
           alt=""
           style="width:52px;height:52px;object-fit:cover;border-radius:50%;border:2px solid var(--bs-primary)">
      <div class="fw-semibold small mt-2 text-truncate"><?= $firstName ?></div>
      <?php if (!empty($user['matric_number'])): ?>
        <div class="badge bg-secondary mt-1" style="font-size:.68rem">
          <i class="bi bi-hash me-1"></i><?= htmlspecialchars($user['matric_number'], ENT_QUOTES) ?>
        </div>
      <?php endif; ?>
      <?php if ($membership && $membership['status'] === 'active'): ?>
        <span class="badge bg-success-subtle text-success mt-1" style="font-size:.68rem">Active Member</span>
      <?php endif; ?>
    </div>

    <div class="dash-sidebar-divider d-none d-lg-block"></div>

    <nav class="dash-sidenav mt-2">

      <a href="<?= BASE_URL ?>/pages/profile.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e8f0fe;color:#1a73e8"><i class="bi bi-person-fill"></i></span>
        Profile
      </a>

      <?php if ($membership && $membership['status'] === 'active'): ?>
      <a href="<?= BASE_URL ?>/pages/id_card.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e6f4ea;color:#1e8e3e"><i class="bi bi-person-badge-fill"></i></span>
        ID Card
      </a>
      <?php else: ?>
      <a href="<?= BASE_URL ?>/pages/payment.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#fff3e0;color:#f57c00"><i class="bi bi-credit-card-fill"></i></span>
        Pay Dues
      </a>
      <?php endif; ?>

      <a href="<?= BASE_URL ?>/pages/announcements.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#fff8e1;color:#f9a825"><i class="bi bi-megaphone-fill"></i></span>
        Notices
      </a>

      <a href="<?= BASE_URL ?>/pages/events.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#fce4ec;color:#d81b60"><i class="bi bi-calendar-event-fill"></i></span>
        Events
      </a>

      <a href="<?= BASE_URL ?>/pages/elections.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#ede7f6;color:#6200ea"><i class="bi bi-ballot-fill"></i></span>
        Elections
        <?php if (!empty($electionAlerts)): ?>
          <span class="badge bg-danger ms-auto" style="font-size:.6rem"><?= count($electionAlerts) ?></span>
        <?php endif; ?>
      </a>

      <a href="<?= BASE_URL ?>/pages/committees.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e0f7fa;color:#00838f"><i class="bi bi-people-fill"></i></span>
        Committees
      </a>

      <div class="dash-sidebar-divider"></div>

      <a href="<?= BASE_URL ?>/pages/directory.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e8f5e9;color:#2e7d32"><i class="bi bi-person-lines-fill"></i></span>
        Directory
      </a>

      <a href="<?= BASE_URL ?>/pages/forum.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e3f2fd;color:#1565c0"><i class="bi bi-chat-dots-fill"></i></span>
        Forum
      </a>

      <a href="<?= BASE_URL ?>/pages/donations.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#fce4ec;color:#c62828"><i class="bi bi-heart-fill"></i></span>
        Donate
      </a>

      <a href="<?= BASE_URL ?>/pages/payments.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e8f5e9;color:#1b5e20"><i class="bi bi-receipt-cutoff"></i></span>
        Receipts
      </a>

      <?php if ($membership && $membership['status'] === 'active'): ?>
      <a href="<?= BASE_URL ?>/pages/my_loans.php" class="dash-sidelink">
        <span class="dash-sideicon" style="background:#e8eaf6;color:#3949ab"><i class="bi bi-bank"></i></span>
        Loans
      </a>
      <?php endif; ?>

    </nav>
  </aside>

  <!-- ── Main Content ───────────────────────────────────────── -->
  <div class="dash-content">
    <?= renderFlash() ?>

    <!-- ── Greeting ──────────────────────────────────────── -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
      <div>
        <h2 class="fw-bold mb-0">Welcome back, <?= $firstName ?>!</h2>
        <p class="text-muted mb-0 small"><?= date('l, d F Y') ?></p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <?php if ($constitutionPdf): ?>
          <a href="<?= BASE_URL ?>/assets/uploads/constitution/<?= urlencode($constitutionPdf) ?>"
             target="_blank" class="btn btn-danger btn-sm" download="Alumni_Constitution.pdf">
            <i class="bi bi-file-earmark-pdf me-1"></i>View Constitution
          </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/pages/profile.php" class="btn btn-outline-primary btn-sm">
          <i class="bi bi-person-gear me-1"></i>Edit Profile
        </a>
      </div>
    </div>

  <?php if ($membership && $membership['status'] === 'expired'): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2">
      <i class="bi bi-exclamation-triangle-fill fs-5"></i>
      <div>
        Your membership expired on <strong><?= formatDate($membership['membership_expiry_date']) ?></strong>.
        <a href="<?= BASE_URL ?>/pages/payment.php" class="alert-link fw-bold">Renew now →</a>
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-4">

    <!-- ── Membership Card ────────────────────────────────── -->
    <div class="col-12 col-lg-5">
      <?php if ($membership && $membership['status'] === 'active'): ?>
        <div class="membership-badge mb-3">
          <p class="small opacity-75 mb-1 text-uppercase tracking-wide">Membership ID</p>
          <div class="membership-id mb-2"><?= htmlspecialchars($membership['membership_id'], ENT_QUOTES) ?></div>
          <span class="badge bg-success rounded-pill px-3 py-2 mb-3">
            <i class="bi bi-check-circle me-1"></i> ACTIVE
          </span>

          <div class="small opacity-75 mb-1">Time Remaining</div>
          <div class="countdown-wrapper" id="countdown-timer"
               data-expiry="<?= htmlspecialchars($membership['membership_expiry_date'], ENT_QUOTES) ?>">
            <!-- Filled by JS countdown -->
          </div>

          <div class="row text-center mt-3">
            <div class="col-6">
              <div class="small opacity-60">Start Date</div>
              <div class="fw-semibold small"><?= formatDate($membership['membership_start_date']) ?></div>
            </div>
            <div class="col-6">
              <div class="small opacity-60">Expiry Date</div>
              <div class="fw-semibold small"><?= formatDate($membership['membership_expiry_date']) ?></div>
            </div>
          </div>
        </div>

        <?php if ($daysLeft <= 30 && $daysLeft > 0): ?>
          <div class="alert alert-warning small mt-2 mb-0 text-center">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            Your membership expires in <strong><?= $daysLeft ?> day<?= $daysLeft !== 1 ? 's' : '' ?></strong>.
            Please renew before it expires.
          </div>
        <?php endif; ?>

        <?php if ($waGroupLink): ?>
          <a href="<?= htmlspecialchars($waGroupLink, ENT_QUOTES) ?>" target="_blank" rel="noopener"
             class="btn btn-success w-100 mt-3">
            <i class="bi bi-whatsapp me-2"></i>Join Alumni WhatsApp Group
          </a>
        <?php endif; ?>

      <?php elseif ($membership && $membership['status'] === 'expired'): ?>
        <div class="card border-danger h-100">
          <div class="card-body text-center py-4">
            <i class="bi bi-x-circle-fill text-danger" style="font-size:3rem"></i>
            <h5 class="fw-bold mt-3">Membership Expired</h5>
            <p class="text-muted small">Expired on <?= formatDate($membership['membership_expiry_date']) ?></p>
            <p class="text-muted small">Your ID: <strong><?= htmlspecialchars($membership['membership_id'], ENT_QUOTES) ?></strong></p>
            <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-warning fw-bold">
              <i class="bi bi-arrow-repeat me-2"></i>Pay Membership Dues
            </a>
          </div>
        </div>

      <?php else: ?>
        <div class="card border-warning h-100">
          <div class="card-body text-center py-4">
            <i class="bi bi-clock-fill text-warning" style="font-size:3rem"></i>
            <?php if ($payment && $payment['status'] === 'pending'): ?>
              <h5 class="fw-bold mt-3">Membership Not Active</h5>
              <p class="text-muted small">Your payment is <strong>pending verification</strong>.<br>You'll be notified once approved.</p>
              <span class="badge bg-warning text-dark px-3 py-2">Awaiting Approval</span>
            <?php else: ?>
              <h5 class="fw-bold mt-3">Membership Not Active</h5>
              <p class="text-muted small">Complete your registration fee payment to activate your account and receive your membership ID.</p>
              <a href="<?= BASE_URL ?>/pages/payment.php" class="btn btn-primary fw-bold">
                <i class="bi bi-credit-card me-2"></i>Pay Registration Fee
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- ── Quick Stats ────────────────────────────────────── -->
    <div class="col-12 col-lg-7">
      <div class="row g-3">
        <div class="col-12 col-sm-6">
          <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-award-fill"></i></div>
            <div>
              <div class="stat-label">Status</div>
              <?php
                $statusClasses = ['active'=>'text-success','pending'=>'text-warning','expired'=>'text-danger'];
                $statusText    = $membership['status'] ?? 'Not Registered';
                $statusClass   = $statusClasses[$statusText] ?? 'text-muted';
              ?>
              <div class="fw-bold <?= $statusClass ?> text-capitalize"><?= ucfirst($statusText) ?></div>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6">
          <div class="stat-card accent">
            <div class="stat-icon orange"><i class="bi bi-calendar-event-fill"></i></div>
            <div>
              <div class="stat-label">Days Remaining</div>
              <div class="fw-bold fs-4"><?= $membership && $membership['status'] === 'active' ? $daysLeft : '—' ?></div>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6">
          <div class="stat-card success">
            <div class="stat-icon green"><i class="bi bi-geo-alt-fill"></i></div>
            <div>
              <div class="stat-label">Location</div>
              <div class="fw-bold small">
                <?= htmlspecialchars($user['country'] === 'Nigeria' ? ($user['state'] ?? '—') : $user['country'], ENT_QUOTES) ?>
              </div>
            </div>
          </div>
        </div>
        <div class="col-12 col-sm-6">
          <div class="stat-card danger">
            <div class="stat-icon red"><i class="bi bi-mortarboard-fill"></i></div>
            <div>
              <div class="stat-label">Graduation</div>
              <div class="fw-bold"><?= $user['graduation_year'] ?? '—' ?></div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Payment History ──────────────────────────────── -->
      <div class="card mt-4">
        <div class="card-header bg-white d-flex align-items-center justify-content-between py-3">
          <h6 class="fw-bold mb-0"><i class="bi bi-receipt me-2"></i>Recent Payments</h6>
          <a href="<?= BASE_URL ?>/pages/payments.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <div class="card-body p-0">
          <?php
            $db   = getDB();
            $stmt = $db->prepare('SELECT * FROM payments WHERE user_id = :uid ORDER BY created_at DESC LIMIT 5');
            $stmt->execute([':uid' => $userId]);
            $recentPayments = $stmt->fetchAll();
          ?>
          <?php if ($recentPayments): ?>
            <div class="table-responsive">
              <table class="table table-custom mb-0">
                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($recentPayments as $p): ?>
                    <tr>
                      <td class="small"><?= formatDate($p['created_at'], 'd M Y') ?></td>
                      <td><?= formatCurrency((float)$p['amount']) ?></td>
                      <td><span class="badge bg-light text-dark text-capitalize"><?= htmlspecialchars($p['method'], ENT_QUOTES) ?></span></td>
                      <td>
                        <span class="status-badge badge-<?= htmlspecialchars($p['status'], ENT_QUOTES) ?>">
                          <?= ucfirst($p['status']) ?>
                        </span>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="text-center py-4 text-muted">
              <i class="bi bi-inbox fs-2"></i>
              <p class="small mt-2">No payment records yet.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div><!-- /row -->

  <!-- ── My Donations ─────────────────────────────────────── -->
  <?php if ($myDonations): ?>
  <div class="mt-4">
    <div class="card">
      <div class="card-header bg-white d-flex align-items-center justify-content-between py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-heart-fill text-danger me-2"></i>My Donations</h6>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-custom mb-0">
            <thead>
              <tr>
                <th>Campaign</th>
                <th>Amount</th>
                <th>Progress</th>
                <th>Status</th>
                <th>Date</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myDonations as $d):
                $dTarget = (float)$d['target_amount'];
                $dRaised = (float)$d['raised'];
                $dPct    = ($dTarget > 0) ? min(100, round($dRaised / $dTarget * 100)) : null;

                // Beneficiary label for this campaign
                if ($d['benef_first']) {
                    $campFor = htmlspecialchars($d['benef_first'] . ' ' . $d['benef_last'], ENT_QUOTES);
                } elseif ($d['beneficiary_name']) {
                    $campFor = htmlspecialchars($d['beneficiary_name'], ENT_QUOTES);
                } else {
                    $campFor = null;
                }
              ?>
              <tr>
                <td>
                  <a href="<?= BASE_URL ?>/pages/donate.php?ref=<?= $d['slug'] ?>"
                     class="fw-semibold small text-decoration-none">
                    <?= htmlspecialchars($d['title'], ENT_QUOTES) ?>
                  </a>
                  <?php if ($campFor): ?>
                    <div class="text-muted" style="font-size:.72rem">
                      <i class="bi bi-person me-1"></i><?= $campFor ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="fw-semibold text-primary"><?= formatCurrency((float)$d['amount']) ?></td>
                <td style="min-width:110px">
                  <?php if ($dPct !== null): ?>
                    <div class="progress" style="height:7px;border-radius:4px">
                      <div class="progress-bar <?= $dPct >= 100 ? 'bg-success' : ($dPct >= 50 ? 'bg-info' : 'bg-warning') ?>"
                           style="width:<?= $dPct ?>%;border-radius:4px"></div>
                    </div>
                    <div style="font-size:.7rem" class="text-muted mt-1"><?= $dPct ?>% of goal</div>
                  <?php else: ?>
                    <span class="text-muted small">Open fundraising</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php
                    $dBadge = ['success' => 'badge-success', 'pending' => 'badge-pending', 'failed' => 'badge-rejected'];
                  ?>
                  <span class="status-badge <?= $dBadge[$d['status']] ?? 'badge-pending' ?>">
                    <?= ucfirst($d['status']) ?>
                  </span>
                </td>
                <td class="text-muted small"><?= formatDate($d['created_at'], 'd M Y') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Election Alerts ──────────────────────────────────────── -->
  <?php if (!empty($electionAlerts)): ?>
  <div class="mt-4">
    <?php foreach ($electionAlerts as $ea): ?>
      <?php if ($ea['type'] === 'vote'): ?>
        <div class="alert alert-success d-flex align-items-center gap-3 mb-2">
          <i class="bi bi-ballot-fill fs-4"></i>
          <div class="flex-grow-1">
            <strong>Voting is open:</strong> <?= htmlspecialchars($ea['pos']['title'], ENT_QUOTES) ?>
            <div class="small text-muted">Closes <?= date('d M Y', strtotime($ea['pos']['voting_end'])) ?></div>
          </div>
          <a href="<?= BASE_URL ?>/pages/elections.php" class="btn btn-success btn-sm text-nowrap">
            <i class="bi bi-hand-index me-1"></i>Vote Now
          </a>
        </div>
      <?php elseif ($ea['type'] === 'apply'): ?>
        <div class="alert alert-primary d-flex align-items-center gap-3 mb-2">
          <i class="bi bi-pencil-square fs-4"></i>
          <div class="flex-grow-1">
            <strong>Applications open:</strong> <?= htmlspecialchars($ea['pos']['title'], ENT_QUOTES) ?>
            <div class="small text-muted">Deadline <?= date('d M Y', strtotime($ea['pos']['application_end'])) ?></div>
          </div>
          <a href="<?= BASE_URL ?>/pages/elections.php" class="btn btn-primary btn-sm text-nowrap">
            <i class="bi bi-pencil me-1"></i>Apply
          </a>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- ── Profile Completeness ──────────────────────────────────── -->
  <?php if ($completeness['pct'] < 100): ?>
  <div class="card mt-4 border-warning">
    <div class="card-body">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <h6 class="fw-bold mb-0">
          <i class="bi bi-person-fill-check me-2 text-warning"></i>Complete Your Profile
        </h6>
        <span class="fw-bold text-warning"><?= $completeness['pct'] ?>%</span>
      </div>
      <div class="progress mb-2" style="height:8px">
        <div class="progress-bar bg-warning" style="width:<?= $completeness['pct'] ?>%"></div>
      </div>
      <p class="text-muted small mb-2">
        A complete profile makes it easier for fellow alumni to connect with you.
      </p>
      <div class="d-flex flex-wrap gap-1 mb-3">
        <?php foreach ($completeness['missing'] as $field): ?>
          <span class="badge bg-light text-dark border"><?= htmlspecialchars($field, ENT_QUOTES) ?></span>
        <?php endforeach; ?>
      </div>
      <a href="<?= BASE_URL ?>/pages/profile.php" class="btn btn-warning btn-sm">
        <i class="bi bi-pencil me-1"></i>Update Profile
      </a>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Security Settings ──────────────────────────────────────── -->
  <div class="card mt-4">
    <div class="card-body">
      <h6 class="fw-bold mb-3"><i class="bi bi-shield-lock-fill me-2 text-primary"></i>Account Security</h6>

      <?php if (!empty($user['two_fa_enabled'])): ?>
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div>
            <div class="fw-semibold small">Two-Factor Authentication (2FA)</div>
            <div class="text-muted small">
              <?= !empty($user['totp_secret'])
                    ? 'Enabled — via Authenticator App.'
                    : 'Enabled — A code is sent to your email on every login.' ?>
            </div>
          </div>
          <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="toggle_2fa">
            <button type="submit" class="btn btn-sm btn-outline-danger">
              <i class="bi bi-toggle-off me-1"></i>Disable 2FA
            </button>
          </form>
        </div>
      <?php else: ?>
        <div class="fw-semibold small mb-1">Two-Factor Authentication (2FA)</div>
        <div class="text-muted small mb-3">Disabled — Enable for extra login security.</div>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#totpSetupModal">
            <i class="bi bi-qr-code me-1"></i>Set Up Authenticator App
          </button>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($user['two_fa_enabled'])): ?>
  <!-- ── Authenticator App Setup Modal ────────────────────────────── -->
  <div class="modal fade" id="totpSetupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form method="post">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="confirm_totp_setup">
          <div class="modal-header">
            <h6 class="modal-title fw-bold"><i class="bi bi-qr-code me-2"></i>Set Up Authenticator App</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body text-center">
            <p class="text-muted small">Scan this QR code with Google Authenticator, Authy, or any TOTP app.</p>
            <div id="totp-qr" class="d-flex justify-content-center my-3"></div>
            <p class="text-muted small mb-1">Can't scan? Enter this key manually:</p>
            <code class="d-block mb-3" style="letter-spacing:1px;word-break:break-all"><?= htmlspecialchars($totpPendingSecret, ENT_QUOTES) ?></code>
            <div class="mb-2 text-start">
              <label class="form-label fw-semibold small">Enter the 6-digit code from your app</label>
              <input type="text" name="totp_code" class="form-control text-center fw-bold"
                     style="font-size:1.4rem;letter-spacing:6px"
                     maxlength="6" pattern="[0-9]{6}" required placeholder="000000">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-circle me-1"></i>Verify & Enable</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <!-- QRCode.js — onload ensures QRCode is defined before rendering -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"
          onload="new QRCode(document.getElementById('totp-qr'), { text: '<?= addslashes(htmlspecialchars($totpSetupUri, ENT_QUOTES)) ?>', width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });"></script>
  <?php endif; ?>

  <!-- ── My Applications ───────────────────────────────────────── -->
  <?php if (!empty($myElectionApps)): ?>
  <div class="card mt-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
      <h6 class="fw-bold mb-0"><i class="bi bi-person-raised-hand me-2"></i>My Election Applications</h6>
      <a href="<?= BASE_URL ?>/pages/elections.php" class="btn btn-sm btn-outline-primary">View Elections</a>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-custom mb-0">
          <thead>
            <tr>
              <th>Position</th>
              <th>Status</th>
              <th>Applied</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($myElectionApps as $ea):
              $eaBadge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
              $eaIcon  = ['pending' => 'bi-hourglass-split', 'approved' => 'bi-check-circle-fill', 'rejected' => 'bi-x-circle-fill'];
            ?>
            <tr>
              <td class="fw-semibold small"><?= htmlspecialchars($ea['position_title'], ENT_QUOTES) ?></td>
              <td>
                <span class="badge bg-<?= $eaBadge[$ea['status']] ?? 'secondary' ?>">
                  <i class="bi <?= $eaIcon[$ea['status']] ?? 'bi-circle' ?> me-1"></i>
                  <?= ucfirst($ea['status']) ?>
                </span>
              </td>
              <td class="text-muted small"><?= formatDate($ea['created_at'], 'd M Y') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

  </div><!-- /dash-content -->
</div><!-- /dash-layout -->

<script>
var dashContent  = document.querySelector('.dash-content');
var _origContent = null;

document.addEventListener('DOMContentLoaded', function() {
  _origContent = dashContent.innerHTML;
});

/* ── Re-execute <script> tags injected via innerHTML ──────── */
function runScripts(container) {
  container.querySelectorAll('script').forEach(function(old) {
    var s = document.createElement('script');
    Array.from(old.attributes).forEach(function(a) { s.setAttribute(a.name, a.value); });
    s.textContent = old.textContent;
    old.parentNode.replaceChild(s, old);
  });
}

/* ── Return to dashboard home content ────────────────────── */
function showDashboard() {
  dashContent.innerHTML = _origContent;
  runScripts(dashContent);
  document.querySelectorAll('.dash-sidelink').forEach(function(a) { a.classList.remove('active'); });
  history.pushState(null, '', '<?= BASE_URL ?>/pages/dashboard.php');
  window.scrollTo(0, 0);
}

/* ── AJAX page loader ─────────────────────────────────────── */
async function loadPage(url, addHistory) {
  // Show loading spinner
  dashContent.innerHTML = '<div class="dash-page-loading"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading…</span></div></div>';

  try {
    var res = await fetch(url, { credentials: 'same-origin' });
    if (res.redirected) { window.location.href = res.url; return; }
    if (!res.ok) throw new Error('HTTP ' + res.status);

    var html = await res.text();
    var doc  = new DOMParser().parseFromString(html, 'text/html');
    var main = doc.querySelector('main');

    if (!main) { window.location.href = url; return; }

    // Back breadcrumb
    var pageLabel = (doc.querySelector('title') || {}).textContent || '';
    pageLabel = pageLabel.split('—')[0].trim();
    var backBtn = '<div class="mb-3 d-flex align-items-center gap-2">'
      + '<button class="btn btn-sm btn-outline-secondary" onclick="showDashboard()">'
      + '<i class="bi bi-arrow-left me-1"></i>Dashboard</button>'
      + (pageLabel ? '<span class="text-muted small fw-medium">' + pageLabel + '</span>' : '')
      + '</div>';

    dashContent.innerHTML = backBtn + main.innerHTML;
    runScripts(dashContent);

    // Highlight the active sidebar link
    document.querySelectorAll('.dash-sidelink').forEach(function(a) {
      a.classList.toggle('active', a.href === url);
    });

    if (addHistory !== false) {
      history.pushState({ dashUrl: url }, '', url);
    }
    window.scrollTo(0, 0);

  } catch(e) {
    window.location.href = url;
  }
}

/* ── Intercept sidebar link clicks ───────────────────────── */
document.querySelectorAll('.dash-sidelink').forEach(function(a) {
  a.addEventListener('click', function(e) {
    e.preventDefault();
    loadPage(this.href);
  });
});

/* ── Off-canvas link clicks (mobile) ─────────────────────── */
document.querySelectorAll('.dash-oc-link').forEach(function(a) {
  a.addEventListener('click', function(e) {
    e.preventDefault();
    var url = this.href;
    var ocEl = document.getElementById('dashOffcanvas');
    var oc = bootstrap.Offcanvas.getInstance(ocEl);
    if (oc) {
      ocEl.addEventListener('hidden.bs.offcanvas', function handler() {
        ocEl.removeEventListener('hidden.bs.offcanvas', handler);
        loadPage(url);
      });
      oc.hide();
    } else {
      loadPage(url);
    }
  });
});

/* ── Browser back / forward ───────────────────────────────── */
window.addEventListener('popstate', function(e) {
  if (e.state && e.state.dashUrl) {
    loadPage(e.state.dashUrl, false);
  } else {
    if (_origContent) {
      dashContent.innerHTML = _origContent;
      runScripts(dashContent);
    } else {
      window.location.reload();
    }
    document.querySelectorAll('.dash-sidelink').forEach(function(a) { a.classList.remove('active'); });
  }
});
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
