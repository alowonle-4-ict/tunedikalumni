<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/paystack.php';
require_once ROOT_PATH . '/includes/mailer.php';
requireLogin();
ensureDuesSchema();

$user       = currentUser();
$userId     = (int)$user['id'];
$membership = getUserMembership($userId);
$bankName   = getSetting('bank_name');
$accNum     = getSetting('account_number');
$accName    = getSetting('account_name');
$psPublic   = getSetting('paystack_public_key');

$paystackEnabled = $psPublic !== '' && getSetting('enable_paystack_payment', '1') === '1';
$offlineEnabled  = getSetting('enable_offline_payment', '1') === '1';
$defaultMethod   = $paystackEnabled ? 'paystack' : ($offlineEnabled ? 'offline' : null);

// Block active members — they cannot access this page at all
if ($membership && $membership['status'] === 'active') {
    setFlash('info', 'Your membership is currently active. You can pay your next dues once it expires.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

$db = getDB();

// Has this member ever paid the one-time registration fee?
$stmt = $db->prepare("SELECT COUNT(*) FROM payments WHERE user_id = :uid AND payment_type = 'registration' AND status = 'success'");
$stmt->execute([':uid' => $userId]);
$hasRegistered = (int)$stmt->fetchColumn() > 0;

$duesPeriods = ['monthly', 'quarterly', 'biannual', 'annually'];
$periodAmounts = [];
foreach ($duesPeriods as $p) {
    $periodAmounts[$p] = duesAmountForPeriod($p);
}

if ($hasRegistered) {
    $paymentType  = 'dues';
    $paymentLabel = 'Membership Dues';
    $pageHeading  = 'Pay Membership Dues';
    $defaultFee   = $periodAmounts['annually'];
} else {
    $paymentType  = 'registration';
    $paymentLabel = 'Registration Fee';
    $pageHeading  = 'Registration Payment';
    $defaultFee   = (float)getSetting('registration_fee', '5000');
}

$error = '';

// ── POST: Initiate Paystack ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'paystack' && !$paystackEnabled) {
    setFlash('danger', 'Online payment is currently unavailable. Please choose another payment method.');
    redirect(BASE_URL . '/pages/payment.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'paystack') {
    verifyCsrf();

    if ($paymentType === 'dues') {
        $period = $_POST['dues_period'] ?? 'annually';
        if (!in_array($period, $duesPeriods, true)) {
            $period = 'annually';
        }
        $fee = duesAmountForPeriod($period);
    } else {
        $period = null;
        $fee    = $defaultFee;
    }

    $reference   = generateReference();
    $callbackUrl = BASE_URL . '/pages/payment_verify.php?reference=' . urlencode($reference);

    $db->prepare(
        'INSERT INTO payments (user_id, amount, method, payment_type, dues_period, status, reference)
         VALUES (:uid, :amt, "paystack", :ptype, :period, "pending", :ref)'
    )->execute([
        ':uid'    => $userId,
        ':amt'    => $fee,
        ':ptype'  => $paymentType,
        ':period' => $period,
        ':ref'    => $reference,
    ]);

    $result = paystackInitialize($user['email'], $fee, $reference, $callbackUrl);

    if ($result['ok']) {
        redirect($result['authorization_url']);
    } else {
        $error = $result['error'];
    }
}

// ── POST: Submit Offline Receipt ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'offline' && !$offlineEnabled) {
    setFlash('danger', 'Bank transfer payment is currently unavailable. Please choose another payment method.');
    redirect(BASE_URL . '/pages/payment.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'offline') {
    verifyCsrf();

    if ($paymentType === 'dues') {
        $period = $_POST['dues_period'] ?? 'annually';
        if (!in_array($period, $duesPeriods, true)) {
            $period = 'annually';
        }
        $fee = duesAmountForPeriod($period);
    } else {
        $period = null;
        $fee    = $defaultFee;
    }

    if (empty($_FILES['receipt']['name'])) {
        $error = 'Please select a receipt file to upload.';
    } else {
        $uploadDir = ROOT_PATH . '/assets/uploads/receipts/';
        $upload    = validateAndSaveUpload($_FILES['receipt'], $uploadDir);

        if (!$upload['ok']) {
            $error = $upload['error'];
        } else {
            $reference = generateReference();
            $db->prepare(
                'INSERT INTO payments (user_id, amount, method, payment_type, dues_period, status, reference, receipt_file)
                 VALUES (:uid, :amt, "offline", :ptype, :period, "pending", :ref, :file)'
            )->execute([
                ':uid'    => $userId,
                ':amt'    => $fee,
                ':ptype'  => $paymentType,
                ':period' => $period,
                ':ref'    => $reference,
                ':file'   => $upload['filename'],
            ]);

            sendReceiptSubmittedEmail($user);
            setFlash('success', 'Receipt uploaded successfully. Your payment is pending verification.');
            redirect(BASE_URL . '/pages/dashboard.php');
        }
    }
}

$pageTitle = 'Membership Payment';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-5" style="max-width:720px">
  <div class="mb-4">
    <a href="<?= BASE_URL ?>/pages/dashboard.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
  </div>

  <div class="text-center mb-4">
    <h2 class="fw-bold"><i class="bi bi-credit-card-fill me-2" style="color:var(--primary)"></i>
      <?= $pageHeading ?>
    </h2>
    <p class="text-muted">
      <?= $paymentLabel ?>:
      <strong class="text-primary" id="feeDisplay"><?= formatCurrency($defaultFee) ?></strong>
    </p>
  </div>

  <?= renderFlash() ?>
  <?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
  <?php endif; ?>

  <?php if ($paymentType === 'dues'): ?>
  <!-- ── Dues Period Selector ────────────────────────────── -->
  <div class="card mb-4">
    <div class="card-body">
      <h6 class="fw-bold mb-3"><i class="bi bi-calendar-range me-2 text-primary"></i>Choose Your Dues Period</h6>
      <div class="row g-2" id="periodSelector">
        <?php foreach ($duesPeriods as $p): ?>
          <div class="col-6 col-sm-3">
            <label class="d-block w-100 h-100">
              <div class="period-card h-100 text-center py-3" data-period-card="<?= $p ?>">
                <input type="radio" name="dues_period_radio" value="<?= $p ?>" class="form-check-input d-none"
                       <?= $p === 'annually' ? 'checked' : '' ?>>
                <div class="fw-bold"><?= duesPeriodLabel($p) ?></div>
                <div class="text-primary fw-semibold small"><?= formatCurrency($periodAmounts[$p]) ?></div>
              </div>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!$defaultMethod): ?>
  <div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle me-1"></i>
    No payment methods are currently available. Please contact the administrator.
  </div>
  <?php else: ?>

  <!-- ── Payment Method Selector ─────────────────────────── -->
  <div class="row g-3 mb-4">
    <!-- Paystack -->
    <div class="col-6">
      <label class="d-block w-100 h-100">
        <div class="payment-method-card h-100 <?= $paystackEnabled ? '' : 'opacity-50' ?>" id="card-paystack">
          <div class="d-flex align-items-center gap-3">
            <input type="radio" name="payment_method" value="paystack" class="form-check-input mt-0"
                   id="radio-paystack" <?= $paystackEnabled ? '' : 'disabled' ?>
                   <?= $defaultMethod === 'paystack' ? 'checked' : '' ?>>
            <div>
              <div class="fw-bold"><i class="bi bi-credit-card me-1 text-primary"></i>Pay Online</div>
              <div class="text-muted small">Paystack — Card, Bank Transfer, USSD</div>
            </div>
          </div>
        </div>
      </label>
    </div>
    <!-- Offline -->
    <div class="col-6">
      <label class="d-block w-100 h-100">
        <div class="payment-method-card h-100 <?= $offlineEnabled ? '' : 'opacity-50' ?>" id="card-offline">
          <div class="d-flex align-items-center gap-3">
            <input type="radio" name="payment_method" value="offline" class="form-check-input mt-0"
                   id="radio-offline" <?= $offlineEnabled ? '' : 'disabled' ?>
                   <?= $defaultMethod === 'offline' ? 'checked' : '' ?>>
            <div>
              <div class="fw-bold"><i class="bi bi-bank me-1 text-warning"></i>Bank Transfer</div>
              <div class="text-muted small">Upload receipt for verification</div>
            </div>
          </div>
        </div>
      </label>
    </div>
  </div>

  <!-- ── Paystack Panel ──────────────────────────────────── -->
  <?php if ($paystackEnabled): ?>
  <div id="paystack-panel" <?= $defaultMethod === 'paystack' ? '' : 'style="display:none"' ?>>
      <div class="card mb-3">
        <div class="card-body">
          <h6 class="fw-bold mb-3"><i class="bi bi-shield-check me-2 text-success"></i>Secure Online Payment</h6>
          <ul class="list-unstyled text-muted small mb-3">
            <li><i class="bi bi-check2 me-2 text-success"></i>Card (Visa, Mastercard, Verve)</li>
            <li><i class="bi bi-check2 me-2 text-success"></i>Bank Transfer</li>
            <li><i class="bi bi-check2 me-2 text-success"></i>USSD</li>
            <li><i class="bi bi-check2 me-2 text-success"></i>Instant activation after payment</li>
          </ul>
          <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="paystack">
            <?php if ($paymentType === 'dues'): ?>
              <input type="hidden" name="dues_period" id="duesPeriodPaystack" value="annually">
            <?php endif; ?>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
              <i class="bi bi-lock-fill me-2"></i>Pay <span class="js-pay-amount"><?= formatCurrency($defaultFee) ?></span> — <?= $paymentLabel ?>
            </button>
          </form>
        </div>
      </div>
  </div>
  <?php endif; ?>

  <!-- ── Offline Panel ───────────────────────────────────── -->
  <?php if ($offlineEnabled): ?>
  <div id="offline-panel" <?= $defaultMethod === 'offline' ? '' : 'style="display:none"' ?>>
    <div class="card mb-3">
      <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-bank me-2 text-warning"></i>Bank Transfer Details</h6>

        <?php if ($bankName && $accNum): ?>
          <table class="table table-bordered table-sm mb-3">
            <tr>
              <th class="bg-light" width="40%">Bank Name</th>
              <td><?= htmlspecialchars($bankName, ENT_QUOTES) ?></td>
            </tr>
            <tr>
              <th class="bg-light">Account Number</th>
              <td class="fw-bold font-monospace"><?= htmlspecialchars($accNum, ENT_QUOTES) ?></td>
            </tr>
            <tr>
              <th class="bg-light">Account Name</th>
              <td><?= htmlspecialchars($accName, ENT_QUOTES) ?></td>
            </tr>
            <tr>
              <th class="bg-light">Amount</th>
              <td class="fw-bold text-primary js-pay-amount"><?= formatCurrency($defaultFee) ?></td>
            </tr>
          </table>
          <div class="alert alert-info small">
            <i class="bi bi-info-circle me-1"></i>
            Transfer the exact amount, then upload your receipt below. Your membership will be activated once verified (usually within 24 hours).
          </div>
        <?php else: ?>
          <div class="alert alert-warning">Bank details have not been configured. Please contact the administrator.</div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="offline">
          <?php if ($paymentType === 'dues'): ?>
            <input type="hidden" name="dues_period" id="duesPeriodOffline" value="annually">
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label fw-semibold">Upload Payment Receipt <span class="text-danger">*</span></label>
            <input type="file" name="receipt" id="receipt-file" class="form-control"
                   accept="image/jpeg,image/png,image/gif,application/pdf" required>
            <div class="form-text">Accepted formats: JPG, PNG, PDF. Max size: 10 MB.</div>
            <div id="file-preview"></div>
          </div>

          <button type="submit" class="btn btn-warning w-100 py-2 fw-semibold">
            <i class="bi bi-upload me-2"></i>Submit Receipt for Verification
          </button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php endif; ?>

</div>

<?php if ($paymentType === 'dues'): ?>
<script>
var _periodAmounts = <?= json_encode($periodAmounts, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var _periodLabels   = <?= json_encode(array_combine($duesPeriods, array_map('duesPeriodLabel', $duesPeriods)), JSON_HEX_TAG) ?>;

function formatNaira(n) {
  return '₦' + Number(n).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function selectPeriod(period) {
  document.querySelectorAll('.period-card').forEach(function(card) {
    var isSelected = card.dataset.periodCard === period;
    card.classList.toggle('selected', isSelected);
    var radio = card.querySelector('input[type=radio]');
    if (radio) radio.checked = isSelected;
  });

  var amount = _periodAmounts[period];
  document.querySelectorAll('.js-pay-amount').forEach(function(el) { el.textContent = formatNaira(amount); });
  document.getElementById('feeDisplay').textContent = formatNaira(amount);

  var pInput = document.getElementById('duesPeriodPaystack');
  var oInput = document.getElementById('duesPeriodOffline');
  if (pInput) pInput.value = period;
  if (oInput) oInput.value = period;
}

document.querySelectorAll('.period-card').forEach(function(card) {
  card.addEventListener('click', function() { selectPeriod(this.dataset.periodCard); });
});

selectPeriod('annually');
</script>
<style>
.period-card {
  border: 2px solid var(--gray-200);
  border-radius: var(--radius-md);
  cursor: pointer;
  transition: border-color .2s, box-shadow .2s, background .2s;
  background: var(--white);
}
.period-card.selected,
.period-card:hover {
  border-color: var(--primary-lt);
  background: #f0f7ff;
  box-shadow: 0 0 0 3px rgba(27,108,168,.12);
}
</style>
<?php endif; ?>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
