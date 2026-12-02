<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/paystack.php';

$slug = trim($_GET['ref'] ?? '');

if ($slug === '') {
    http_response_code(404);
    die('Campaign not found.');
}

$db   = getDB();
$stmt = $db->prepare(
    'SELECT dc.*,
            bu.first_name AS benef_first, bu.last_name AS benef_last
     FROM donation_campaigns dc
     LEFT JOIN users bu ON bu.id = dc.beneficiary_user_id
     WHERE dc.slug = :slug LIMIT 1'
);
$stmt->execute([':slug' => $slug]);
$campaign = $stmt->fetch();

if (!$campaign || $campaign['status'] === 'draft') {
    http_response_code(404);
    die('Campaign not found.');
}

// Stats
$statsStmt = $db->prepare(
    'SELECT COALESCE(SUM(amount),0) AS raised, COUNT(*) AS donors
     FROM donation_payments
     WHERE campaign_id = :cid AND status = "success"'
);
$statsStmt->execute([':cid' => $campaign['id']]);
$stats = $statsStmt->fetch();

// Withdrawals
$wStmt = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM donation_withdrawals WHERE campaign_id = :cid');
$wStmt->execute([':cid' => $campaign['id']]);
$withdrawn = (float)$wStmt->fetchColumn();

$target    = (float)$campaign['target_amount'];
$raised    = (float)$stats['raised'];
$donors    = (int)$stats['donors'];
$available = max(0, $raised - $withdrawn);
$pct       = ($target > 0) ? min(100, round($available / $target * 100)) : null;
$isClosed  = $campaign['status'] === 'closed';
$isGoalMet = ($target > 0 && $available >= $target);

// Deadline check
$deadlinePassed = false;
$daysLeft = null;
if ($campaign['deadline']) {
    $diff = (new DateTime('today'))->diff(new DateTime($campaign['deadline']));
    if ($diff->invert) {
        $deadlinePassed = true;
    } else {
        $daysLeft = (int)$diff->days;
    }
}

$canDonate = !$isClosed && !$deadlinePassed;

// Beneficiary label
if ($campaign['beneficiary_user_id'] && $campaign['benef_first']) {
    $benefLabel = $campaign['benef_first'] . ' ' . $campaign['benef_last'];
    $benefType  = 'member';
} elseif ($campaign['beneficiary_name']) {
    $benefLabel = $campaign['beneficiary_name'];
    $benefType  = 'project';
} else {
    $benefLabel = null;
    $benefType  = 'general';
}

$siteName = getSetting('site_name', 'TUNEDIK Alumni');
$psPublic = getSetting('paystack_public_key');
$error    = '';

// ── POST: Initiate Paystack donation ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canDonate) {
    verifyCsrf();

    $donorName  = trim($_POST['donor_name']  ?? '');
    $donorEmail = trim($_POST['donor_email'] ?? '');
    $amount     = (float)($_POST['amount']   ?? 0);
    $message    = trim($_POST['message']     ?? '');
    $isAnon     = isset($_POST['is_anonymous']) ? 1 : 0;

    if ($donorName === '') {
        $error = 'Please enter your name.';
    } elseif (!filter_var($donorEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($amount < 100) {
        $error = 'Minimum donation amount is ₦100.';
    } else {
        $reference   = 'DON-' . strtoupper(bin2hex(random_bytes(8))) . '-' . time();
        $callbackUrl = BASE_URL . '/pages/donate_verify.php?reference=' . urlencode($reference);

        // Save as pending before redirecting
        $db->prepare(
            'INSERT INTO donation_payments
             (campaign_id, donor_name, donor_email, amount, reference, method, status, message, is_anonymous)
             VALUES (:cid, :dn, :de, :amt, :ref, "paystack", "pending", :msg, :anon)'
        )->execute([
            ':cid'  => $campaign['id'],
            ':dn'   => $donorName,
            ':de'   => $donorEmail,
            ':amt'  => $amount,
            ':ref'  => $reference,
            ':msg'  => $message ?: null,
            ':anon' => $isAnon,
        ]);

        $result = paystackInitialize($donorEmail, $amount, $reference, $callbackUrl);

        if ($result['ok']) {
            redirect($result['authorization_url']);
        } else {
            // Remove the pending record if Paystack init fails
            $db->prepare('DELETE FROM donation_payments WHERE reference = :ref')
               ->execute([':ref' => $reference]);
            $error = $result['error'];
        }
    }
}

// ── Donors list (public) ──────────────────────────────────────
$publicDonors = [];
if ($campaign['show_donors']) {
    $donStmt = $db->prepare(
        'SELECT donor_name, amount, message, is_anonymous, created_at
         FROM donation_payments
         WHERE campaign_id = :cid AND status = "success"
         ORDER BY created_at DESC
         LIMIT 50'
    );
    $donStmt->execute([':cid' => $campaign['id']]);
    $publicDonors = $donStmt->fetchAll();
}

$pageTitle = htmlspecialchars($campaign['title'], ENT_QUOTES);
$siteFav = getSetting('favicon') ? BASE_URL . '/assets/uploads/favicon/' . getSetting('favicon') : BASE_URL . '/assets/img/favicon.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?> — <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <meta name="description" content="<?= htmlspecialchars(strip_tags($campaign['description'] ?? ''), ENT_QUOTES) ?>">
  <link rel="icon" href="<?= $siteFav ?>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <style>
    body { background: #f8f9fa; }
    .donate-hero {
      background: linear-gradient(135deg, #1a237e 0%, #283593 50%, #1565c0 100%);
      color: #fff;
      padding: 3rem 0 5rem;
    }
    .donate-card {
      background: #fff;
      border-radius: 16px;
      box-shadow: 0 8px 32px rgba(0,0,0,.12);
      margin-top: -3rem;
    }
    .amount-btn {
      cursor: pointer;
      border: 2px solid #dee2e6;
      border-radius: 8px;
      padding: .5rem 1rem;
      transition: .15s;
      background: #fff;
      font-weight: 600;
    }
    .amount-btn:hover, .amount-btn.active {
      border-color: #1565c0;
      background: #e8f0fe;
      color: #1565c0;
    }
    .progress-hero { height: 16px; border-radius: 8px; }
    .donor-item {
      border-left: 3px solid #e8f0fe;
      padding: .5rem .75rem;
      margin-bottom: .5rem;
      border-radius: 0 8px 8px 0;
      background: #f8f9fa;
    }
  </style>
</head>
<body>

<!-- ── Top bar ────────────────────────────────────────────────── -->
<nav class="navbar navbar-dark py-2" style="background:rgba(0,0,0,.15);position:absolute;width:100%;z-index:10">
  <div class="container">
    <a class="navbar-brand fw-bold small" href="<?= BASE_URL ?>">
      <i class="bi bi-mortarboard-fill me-1"></i><?= htmlspecialchars($siteName, ENT_QUOTES) ?>
    </a>
  </div>
</nav>

<!-- ── Hero ──────────────────────────────────────────────────── -->
<div class="donate-hero pt-5">
  <div class="container" style="max-width:760px">
    <div class="pt-4 pb-2">
      <?php if ($benefType === 'member'): ?>
        <span class="badge bg-white text-primary mb-2">
          <i class="bi bi-person-fill me-1"></i>Support for a Member
        </span>
      <?php elseif ($benefType === 'project'): ?>
        <span class="badge bg-white text-secondary mb-2">
          <i class="bi bi-folder-fill me-1"></i>Project / Cause
        </span>
      <?php endif; ?>

      <h1 class="fw-bold mb-2"><?= htmlspecialchars($campaign['title'], ENT_QUOTES) ?></h1>

      <?php if ($benefLabel): ?>
        <p class="mb-3 opacity-75">
          <i class="bi bi-<?= $benefType === 'member' ? 'person' : 'collection' ?> me-1"></i>
          For: <strong><?= htmlspecialchars($benefLabel, ENT_QUOTES) ?></strong>
        </p>
      <?php endif; ?>

      <?php if ($campaign['description']): ?>
        <p class="opacity-90" style="max-width:560px">
          <?= nl2br(htmlspecialchars($campaign['description'], ENT_QUOTES)) ?>
        </p>
      <?php endif; ?>

      <!-- Progress bar -->
      <div class="mt-4">
        <?php if ($target > 0): ?>
          <div class="d-flex justify-content-between mb-1">
            <strong><?= formatCurrency($available) ?> available</strong>
            <span class="opacity-75">of <?= formatCurrency($target) ?> goal</span>
          </div>
          <div class="progress progress-hero mb-2">
            <div class="progress-bar <?= $pct >= 100 ? 'bg-success' : 'bg-warning' ?>"
                 style="width:<?= $pct ?>%"></div>
          </div>
          <div class="d-flex justify-content-between opacity-75 small">
            <span><?= $pct ?>% funded</span>
            <span><?= number_format($donors) ?> donor<?= $donors !== 1 ? 's' : '' ?></span>
          </div>
          <?php if ($withdrawn > 0): ?>
            <div class="mt-2 small opacity-75">
              <i class="bi bi-info-circle me-1"></i>
              <?= formatCurrency($raised) ?> raised &mdash; <?= formatCurrency($withdrawn) ?> disbursed
            </div>
          <?php endif; ?>
        <?php else: ?>
          <div class="d-flex gap-4">
            <div>
              <div class="fw-bold fs-4"><?= formatCurrency($available) ?></div>
              <div class="opacity-75 small"><?= $withdrawn > 0 ? 'available balance' : 'raised so far' ?></div>
            </div>
            <div>
              <div class="fw-bold fs-4"><?= number_format($donors) ?></div>
              <div class="opacity-75 small">donor<?= $donors !== 1 ? 's' : '' ?></div>
            </div>
          </div>
          <?php if ($withdrawn > 0): ?>
            <div class="mt-2 small opacity-75">
              <i class="bi bi-info-circle me-1"></i>
              <?= formatCurrency($raised) ?> raised &mdash; <?= formatCurrency($withdrawn) ?> disbursed
            </div>
          <?php endif; ?>
        <?php endif; ?>

        <?php if ($daysLeft !== null): ?>
          <div class="mt-2 small opacity-75">
            <i class="bi bi-clock me-1"></i><?= $daysLeft ?> day<?= $daysLeft !== 1 ? 's' : '' ?> remaining
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- ── Main content ──────────────────────────────────────────── -->
<div class="container pb-5" style="max-width:760px">
  <div class="donate-card p-4 p-md-5 mb-4">

    <?php if (!empty($_GET['donated'])): ?>
      <div class="alert alert-success d-flex gap-2 align-items-center mb-4">
        <i class="bi bi-heart-fill fs-4 text-danger"></i>
        <div>
          <strong>Thank you for your donation!</strong><br>
          <span class="small">Your contribution has been received and will be applied to this campaign.</span>
        </div>
      </div>
    <?php endif; ?>

    <?= renderFlash() ?>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <?php if ($isClosed): ?>
      <div class="text-center py-4">
        <i class="bi bi-lock-fill text-muted" style="font-size:3rem"></i>
        <h4 class="fw-bold mt-3">This campaign has ended</h4>
        <p class="text-muted">Thank you to everyone who contributed.</p>
        <?php if ($raised > 0): ?>
          <div class="mt-3 p-3 bg-light rounded">
            <div class="fw-bold fs-5"><?= formatCurrency($raised) ?> raised</div>
            <?php if ($withdrawn > 0): ?>
              <div class="text-muted small"><?= formatCurrency($withdrawn) ?> disbursed &middot; <?= formatCurrency($available) ?> remaining</div>
            <?php endif; ?>
            <div class="text-muted small">from <?= number_format($donors) ?> donor<?= $donors !== 1 ? 's' : '' ?></div>
          </div>
        <?php endif; ?>
      </div>

    <?php elseif ($deadlinePassed): ?>
      <div class="text-center py-4">
        <i class="bi bi-calendar-x text-warning" style="font-size:3rem"></i>
        <h4 class="fw-bold mt-3">Campaign deadline has passed</h4>
        <p class="text-muted">This campaign's deadline was <?= formatDate($campaign['deadline']) ?>.</p>
      </div>

    <?php elseif ($isGoalMet): ?>
      <div class="alert alert-success text-center mb-4">
        <i class="bi bi-trophy-fill fs-3 text-warning"></i>
        <div class="fw-bold mt-2">Goal Reached!</div>
        <div class="small">This campaign has met its target of <?= formatCurrency($target) ?>.</div>
      </div>
      <!-- Still allow donations after goal is met -->
      <?php include __DIR__ . '/donate_form_fragment.php'; // inline below ?>

    <?php else: ?>
      <?php if (!$psPublic): ?>
        <div class="alert alert-warning">
          <i class="bi bi-exclamation-triangle me-2"></i>
          Online payment is not currently available. Please contact the alumni association to donate directly.
        </div>
      <?php else: ?>

        <h5 class="fw-bold mb-4"><i class="bi bi-heart me-2 text-danger"></i>Make a Donation</h5>

        <form method="POST">
          <?= csrfField() ?>

          <!-- Suggested amounts -->
          <div class="mb-4">
            <label class="form-label fw-semibold">Select or Enter Amount</label>
            <div class="d-flex flex-wrap gap-2 mb-2" id="amount-presets">
              <?php foreach ([500, 1000, 2000, 5000, 10000, 20000] as $preset): ?>
                <button type="button" class="amount-btn" data-amount="<?= $preset ?>">
                  <?= formatCurrency($preset) ?>
                </button>
              <?php endforeach; ?>
              <button type="button" class="amount-btn" data-amount="custom">Custom</button>
            </div>
            <div class="input-group" id="custom-amount-wrap" style="display:none">
              <span class="input-group-text">₦</span>
              <input type="number" id="custom-amount-input" class="form-control"
                     placeholder="Enter amount" min="100" step="0.01">
            </div>
            <input type="hidden" name="amount" id="amount-hidden" required>
            <div class="form-text">Minimum donation: ₦100</div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Your Name <span class="text-danger">*</span></label>
              <input type="text" name="donor_name" class="form-control"
                     value="<?= isset($_POST['donor_name']) ? htmlspecialchars($_POST['donor_name'], ENT_QUOTES) : '' ?>"
                     placeholder="Full name" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
              <input type="email" name="donor_email" class="form-control"
                     value="<?= isset($_POST['donor_email']) ? htmlspecialchars($_POST['donor_email'], ENT_QUOTES) : '' ?>"
                     placeholder="your@email.com" required>
              <div class="form-text">Your receipt will be sent here.</div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Leave a Message (optional)</label>
            <textarea name="message" class="form-control" rows="2"
                      placeholder="Words of encouragement or a note to the beneficiary..."><?= isset($_POST['message']) ? htmlspecialchars($_POST['message'], ENT_QUOTES) : '' ?></textarea>
          </div>

          <div class="mb-4 form-check">
            <input type="checkbox" class="form-check-input" name="is_anonymous" id="anon-check">
            <label class="form-check-label" for="anon-check">
              Donate anonymously (your name won't appear on the donors list)
            </label>
          </div>

          <button type="submit" class="btn btn-primary btn-lg w-100 py-3 fw-bold" id="donate-btn" disabled>
            <i class="bi bi-lock-fill me-2"></i><span id="donate-btn-label">Select an amount to continue</span>
          </button>
          <div class="text-center mt-2 small text-muted">
            <i class="bi bi-shield-check me-1 text-success"></i>Secured by Paystack
          </div>
        </form>

      <?php endif; ?>
    <?php endif; ?>

  </div>

  <!-- ── Donors list ───────────────────────────────────────────── -->
  <?php if ($publicDonors): ?>
    <div class="card">
      <div class="card-header bg-white py-3">
        <h6 class="fw-bold mb-0">
          <i class="bi bi-people-fill me-2 text-primary"></i>
          Donors (<?= number_format(count($publicDonors)) ?>)
        </h6>
      </div>
      <div class="card-body">
        <?php foreach ($publicDonors as $d): ?>
          <div class="donor-item d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-semibold small">
                <?= $d['is_anonymous'] ? '<span class="text-muted fst-italic">Anonymous</span>' : htmlspecialchars($d['donor_name'], ENT_QUOTES) ?>
              </div>
              <?php if ($d['message']): ?>
                <div class="text-muted" style="font-size:.78rem;font-style:italic">
                  "<?= htmlspecialchars($d['message'], ENT_QUOTES) ?>"
                </div>
              <?php endif; ?>
            </div>
            <div class="text-end">
              <div class="fw-bold text-primary small"><?= formatCurrency((float)$d['amount']) ?></div>
              <div class="text-muted" style="font-size:.7rem"><?= formatDate($d['created_at'], 'd M Y') ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

</div>

<footer class="text-center py-3 text-muted small" style="border-top:1px solid #dee2e6">
  <a href="<?= BASE_URL ?>" class="text-muted text-decoration-none">
    <?= htmlspecialchars($siteName, ENT_QUOTES) ?>
  </a>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
  var hiddenInput = document.getElementById('amount-hidden');
  var donateBtn   = document.getElementById('donate-btn');
  var btnLabel    = document.getElementById('donate-btn-label');
  var customWrap  = document.getElementById('custom-amount-wrap');
  var customInput = document.getElementById('custom-amount-input');

  if (!donateBtn) return; // campaign closed

  function setAmount(val) {
    hiddenInput.value = val;
    if (val) {
      var fmt = '₦' + parseFloat(val).toLocaleString('en-NG', {minimumFractionDigits: 2});
      btnLabel.textContent = 'Donate ' + fmt + ' Now';
      donateBtn.disabled = false;
    } else {
      btnLabel.textContent = 'Select an amount to continue';
      donateBtn.disabled = true;
    }
  }

  document.querySelectorAll('.amount-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      document.querySelectorAll('.amount-btn').forEach(function(b) { b.classList.remove('active'); });
      this.classList.add('active');

      if (this.dataset.amount === 'custom') {
        customWrap.style.display = '';
        customInput.focus();
        setAmount('');
      } else {
        customWrap.style.display = 'none';
        setAmount(this.dataset.amount);
      }
    });
  });

  customInput.addEventListener('input', function() {
    var v = parseFloat(this.value);
    setAmount(v >= 100 ? v : '');
  });
})();
</script>

</body>
</html>
