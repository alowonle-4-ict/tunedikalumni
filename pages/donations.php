<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$db = getDB();

// Active campaigns with stats
$stmt = $db->prepare(
    'SELECT dc.*,
            bu.first_name AS benef_first, bu.last_name AS benef_last,
            COALESCE(ds.raised, 0) AS raised,
            COALESCE(ds.donors, 0) AS donors,
            COALESCE(dw.withdrawn, 0) AS withdrawn
     FROM donation_campaigns dc
     LEFT JOIN users bu ON bu.id = dc.beneficiary_user_id
     LEFT JOIN (
         SELECT campaign_id, SUM(amount) AS raised, COUNT(*) AS donors
         FROM donation_payments WHERE status = "success"
         GROUP BY campaign_id
     ) ds ON ds.campaign_id = dc.id
     LEFT JOIN (
         SELECT campaign_id, SUM(amount) AS withdrawn
         FROM donation_withdrawals GROUP BY campaign_id
     ) dw ON dw.campaign_id = dc.id
     WHERE dc.status IN ("active","closed")
     ORDER BY dc.status ASC, dc.created_at DESC'
);
$stmt->execute();
$campaigns = $stmt->fetchAll();

$pageTitle = 'Donation Campaigns';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4" style="max-width:900px">
  <div class="mb-4">
    <a href="<?= BASE_URL ?>/pages/dashboard.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
  </div>

  <?= renderFlash() ?>

  <div class="d-flex align-items-center justify-content-between mb-4">
    <div>
      <h4 class="fw-bold mb-0"><i class="bi bi-heart-fill text-danger me-2"></i>Donation Campaigns</h4>
      <p class="text-muted small mb-0">Support a cause or a fellow alumni member</p>
    </div>
  </div>

  <?php if (empty($campaigns)): ?>
    <div class="card">
      <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-heart fs-1 d-block mb-3 text-danger opacity-25"></i>
        <h6>No active campaigns at the moment</h6>
        <p class="small">Check back soon for new donation campaigns.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($campaigns as $c):
        $target    = (float)$c['target_amount'];
        $raised    = (float)$c['raised'];
        $withdrawn = (float)$c['withdrawn'];
        $available = max(0, $raised - $withdrawn);
        $pct       = ($target > 0) ? min(100, round($available / $target * 100)) : null;
        $isClosed  = $c['status'] === 'closed';
        $deadline = $c['deadline'] ? new DateTime($c['deadline']) : null;
        $daysLeft = $deadline ? (new DateTime('today'))->diff($deadline)->days * ($deadline >= new DateTime('today') ? 1 : -1) : null;

        if ($c['benef_first']) {
            $forLabel = htmlspecialchars($c['benef_first'] . ' ' . $c['benef_last'], ENT_QUOTES);
        } elseif ($c['beneficiary_name']) {
            $forLabel = htmlspecialchars($c['beneficiary_name'], ENT_QUOTES);
        } else {
            $forLabel = null;
        }
      ?>
      <div class="col-md-6">
        <div class="card h-100 shadow-sm <?= $isClosed ? 'opacity-75' : '' ?>">
          <div class="card-body d-flex flex-column gap-3">

            <!-- Title + status -->
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div>
                <h6 class="fw-bold mb-1"><?= htmlspecialchars($c['title'], ENT_QUOTES) ?></h6>
                <?php if ($forLabel): ?>
                  <div class="text-muted small"><i class="bi bi-person me-1"></i>For <?= $forLabel ?></div>
                <?php endif; ?>
              </div>
              <?php if ($isClosed): ?>
                <span class="badge bg-secondary flex-shrink-0">Closed</span>
              <?php else: ?>
                <span class="badge bg-success flex-shrink-0">Active</span>
              <?php endif; ?>
            </div>

            <!-- Description -->
            <?php if ($c['description']): ?>
              <p class="text-muted small mb-0" style="line-height:1.5">
                <?= htmlspecialchars(mb_substr(strip_tags($c['description']), 0, 120), ENT_QUOTES) ?>…
              </p>
            <?php endif; ?>

            <!-- Progress -->
            <?php if ($pct !== null): ?>
              <div>
                <div class="d-flex justify-content-between small mb-1">
                  <span class="fw-semibold"><?= formatCurrency($available) ?> available</span>
                  <span class="text-muted">of <?= formatCurrency($target) ?></span>
                </div>
                <div class="progress" style="height:8px;border-radius:4px">
                  <div class="progress-bar <?= $pct >= 100 ? 'bg-success' : ($pct >= 50 ? 'bg-info' : 'bg-warning') ?>"
                       style="width:<?= $pct ?>%;border-radius:4px"></div>
                </div>
                <div class="d-flex justify-content-between mt-1" style="font-size:.72rem">
                  <span class="text-muted"><?= $pct ?>% funded &middot; <?= $c['donors'] ?> donor<?= $c['donors'] != 1 ? 's' : '' ?></span>
                  <?php if ($daysLeft !== null && !$isClosed): ?>
                    <span class="<?= $daysLeft <= 3 ? 'text-danger fw-semibold' : 'text-muted' ?>">
                      <?= $daysLeft > 0 ? $daysLeft . ' day' . ($daysLeft != 1 ? 's' : '') . ' left' : 'Ends today' ?>
                    </span>
                  <?php endif; ?>
                </div>
                <?php if ($withdrawn > 0): ?>
                  <div class="mt-1 text-muted" style="font-size:.7rem">
                    <i class="bi bi-info-circle me-1"></i><?= formatCurrency($raised) ?> raised &mdash; <?= formatCurrency($withdrawn) ?> disbursed
                  </div>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="text-muted small">
                <i class="bi bi-infinity me-1"></i>Open fundraising &middot; <?= $c['donors'] ?> donor<?= $c['donors'] != 1 ? 's' : '' ?>
                <?php if ($withdrawn > 0): ?>
                  <br><i class="bi bi-info-circle me-1"></i><?= formatCurrency($raised) ?> raised &mdash; <?= formatCurrency($withdrawn) ?> disbursed
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Action button -->
            <div class="mt-auto">
              <a href="<?= BASE_URL ?>/pages/donate.php?ref=<?= urlencode($c['slug']) ?>"
                 class="btn btn-sm <?= $isClosed ? 'btn-outline-secondary' : 'btn-danger' ?> w-100">
                <?php if ($isClosed): ?>
                  <i class="bi bi-eye me-1"></i>View Campaign
                <?php else: ?>
                  <i class="bi bi-heart-fill me-1"></i>Donate Now
                <?php endif; ?>
              </a>
            </div>

          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
