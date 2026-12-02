<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$userId = (int)$user['id'];

// Must be active member
$membership = getUserMembership($userId);
if (!$membership || $membership['status'] !== 'active') {
    setFlash('danger', 'Only active members can apply for a loan.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

// Demo account must never see other members' names/IDs in the guarantor list
if (!empty($user['is_demo'])) {
    setFlash('warning', 'Loan applications are disabled for the demo account.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

$db = getDB();

// Must not have an existing pending/active loan
$existingLoan = getUserActiveLoan($userId);
if ($existingLoan) {
    setFlash('warning', 'You already have a loan in progress. Please check your loan status.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

// Must not be an active guarantor for someone else
if (isActiveGuarantor($userId)) {
    setFlash('warning', 'You cannot apply for a loan while you are actively guaranteeing another member\'s loan. Wait until their loan is fully repaid.');
    redirect(BASE_URL . '/pages/my_loans.php');
}

// ── Handle POST ───────────────────────────────────────────────
$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $amount          = (float)str_replace(',', '', $_POST['amount'] ?? 0);
    $purpose         = trim($_POST['purpose'] ?? '');
    $bankName        = trim($_POST['bank_name'] ?? '');
    $accountNumber   = trim($_POST['account_number'] ?? '');
    $accountName     = trim($_POST['account_name'] ?? '');
    $repayPeriod     = (int)($_POST['repayment_period'] ?? 0);
    $guarantor1Id    = (int)($_POST['guarantor1'] ?? 0);
    $guarantor2Id    = (int)($_POST['guarantor2'] ?? 0);

    // Auto-calculate monthly principal (same logic as JS: ceil(amount / period))
    $monthlyAmount   = ($amount > 0 && $repayPeriod > 0)
                       ? (float)ceil($amount / $repayPeriod)
                       : 0.0;

    $old = compact('purpose', 'repayPeriod', 'amount', 'bankName', 'accountNumber', 'accountName');

    if ($amount < 1000) $errors[] = 'Loan amount must be at least ₦1,000.';
    if (empty($purpose)) $errors[] = 'Please state the purpose of the loan.';
    if (empty($bankName)) $errors[] = 'Please enter your bank name.';
    if (!preg_match('/^\d{10}$/', $accountNumber)) $errors[] = 'Account number must be exactly 10 digits.';
    if (empty($accountName)) $errors[] = 'Please enter the account name.';
    if ($repayPeriod < 1 || $repayPeriod > 24) $errors[] = 'Repayment period must be between 1 and 24 months.';
    if (!$guarantor1Id || !$guarantor2Id) $errors[] = 'Please select both guarantors.';
    if ($guarantor1Id === $guarantor2Id) $errors[] = 'You must select two different guarantors.';
    if ($guarantor1Id === $userId || $guarantor2Id === $userId) $errors[] = 'You cannot be your own guarantor.';

    // Validate guarantors are active members and not already busy guaranteeing
    foreach ([$guarantor1Id, $guarantor2Id] as $gId) {
        if (!$gId) continue;
        $gMem = $db->prepare(
            "SELECT m.status FROM memberships m WHERE m.user_id = :uid AND m.status = 'active' LIMIT 1"
        );
        $gMem->execute([':uid' => $gId]);
        if (!$gMem->fetch()) {
            $errors[] = 'One or both selected guarantors are not active members.';
            break;
        }
        // Check if this guarantor is already busy
        $gBusy = $db->prepare(
            "SELECT COUNT(*) FROM loan_guarantors lg
             JOIN loans l ON l.id = lg.loan_id
             WHERE lg.guarantor_user_id = :uid
               AND lg.status = 'accepted'
               AND l.status NOT IN ('rejected','completed')"
        );
        $gBusy->execute([':uid' => $gId]);
        if ((int)$gBusy->fetchColumn() > 0) {
            $gUser = $db->prepare('SELECT first_name, last_name FROM users WHERE id = :id LIMIT 1');
            $gUser->execute([':id' => $gId]);
            $gRow = $gUser->fetch();
            $errors[] = htmlspecialchars($gRow['first_name'] . ' ' . $gRow['last_name'], ENT_QUOTES) .
                        ' is already guaranteeing another active loan and cannot be selected.';
        }
    }

    if (empty($errors)) {
        $db->prepare(
            'INSERT INTO loans (user_id, amount, purpose, bank_name, account_number, account_name,
                                repayment_period, monthly_amount, status)
             VALUES (:uid, :amt, :purpose, :bank, :accnum, :accname, :period, :monthly, "pending_guarantors")'
        )->execute([
            ':uid'     => $userId,
            ':amt'     => $amount,
            ':purpose' => $purpose,
            ':bank'    => $bankName,
            ':accnum'  => $accountNumber,
            ':accname' => $accountName,
            ':period'  => $repayPeriod,
            ':monthly' => $monthlyAmount,
        ]);
        $loanId = (int)$db->lastInsertId();

        // Insert guarantors
        foreach ([$guarantor1Id, $guarantor2Id] as $gId) {
            $db->prepare(
                'INSERT INTO loan_guarantors (loan_id, guarantor_user_id) VALUES (:lid, :gid)'
            )->execute([':lid' => $loanId, ':gid' => $gId]);
        }

        // Notify each guarantor
        $applicantName = htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES);
        foreach ([$guarantor1Id, $guarantor2Id] as $gId) {
            pushNotification(
                $gId,
                'Loan Guarantor Request',
                "{$applicantName} has selected you as a guarantor for a loan of " .
                    formatCurrency($amount) . ". Please respond to the request.",
                BASE_URL . '/pages/loan_guarantee.php?loan_id=' . $loanId,
                'warning'
            );
        }

        logAudit($userId, 'loan_apply', "Applied for loan of " . formatCurrency($amount));
        setFlash('success', 'Loan application submitted. Your selected guarantors have been notified.');
        redirect(BASE_URL . '/pages/my_loans.php');
    }
}

// ── Load active members for guarantor selects (exclude self) ──
$activeMembersStmt = $db->prepare(
    "SELECT u.id, u.first_name, u.last_name, m.membership_id
     FROM users u
     JOIN memberships m ON m.user_id = u.id
     WHERE m.status = 'active' AND u.id != :uid
     ORDER BY u.first_name, u.last_name"
);
$activeMembersStmt->execute([':uid' => $userId]);
$activeMembers = $activeMembersStmt->fetchAll();

// Mark which members are already busy as guarantors
$busyGuarantors = [];
foreach ($activeMembers as $m) {
    $chk = $db->prepare(
        "SELECT COUNT(*) FROM loan_guarantors lg
         JOIN loans l ON l.id = lg.loan_id
         WHERE lg.guarantor_user_id = :uid
           AND lg.status = 'accepted'
           AND l.status NOT IN ('rejected','completed')"
    );
    $chk->execute([':uid' => $m['id']]);
    if ((int)$chk->fetchColumn() > 0) $busyGuarantors[] = (int)$m['id'];
}

$pageTitle = 'Apply for Loan';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4" style="max-width:700px">
  <?= renderFlash() ?>

  <div class="d-flex align-items-center gap-3 mb-4">
    <a href="<?= BASE_URL ?>/pages/my_loans.php" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-arrow-left"></i>
    </a>
    <div>
      <h4 class="fw-bold mb-0"><i class="bi bi-bank me-2 text-primary"></i>Apply for a Loan</h4>
      <p class="text-muted small mb-0">Fill in the details below and select two active member guarantors.</p>
    </div>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>
      <ul class="mb-0 ps-3">
        <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e, ENT_QUOTES) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">
    <?= csrfField() ?>

    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header fw-semibold bg-primary text-white">
        <i class="bi bi-cash-coin me-2"></i>Loan Details
      </div>
      <div class="card-body p-4">

        <div class="mb-3">
          <label class="form-label fw-semibold">Loan Amount (₦) <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text">₦</span>
            <input type="number" name="amount" class="form-control form-control-lg"
                   min="1000" step="100"
                   value="<?= htmlspecialchars((string)($old['amount'] ?? ''), ENT_QUOTES) ?>"
                   placeholder="e.g. 50000" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Purpose of Loan <span class="text-danger">*</span></label>
          <textarea name="purpose" class="form-control" rows="3"
                    placeholder="Briefly describe why you need this loan..." required><?= htmlspecialchars($old['purpose'] ?? '', ENT_QUOTES) ?></textarea>
        </div>

        <div class="row g-3">
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Repayment Period <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="number" name="repayment_period" class="form-control"
                     min="1" max="24"
                     value="<?= htmlspecialchars((string)($old['repayPeriod'] ?? ''), ENT_QUOTES) ?>"
                     placeholder="e.g. 6" required id="repayPeriodInput">
              <span class="input-group-text">months</span>
            </div>
            <div class="form-text">Between 1 and 24 months.</div>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Monthly Principal</label>
            <div class="input-group">
              <span class="input-group-text">₦</span>
              <input type="text" class="form-control bg-light text-muted" id="monthlyDisplay"
                     readonly placeholder="Auto-calculated" tabindex="-1">
            </div>
            <div class="form-text">= Loan amount ÷ months. ₦150 fee added per payment.</div>
            <!-- Hidden field carries the calculated value to PHP -->
            <input type="hidden" name="monthly_amount" id="monthlyInput"
                   value="<?= htmlspecialchars((string)($old['monthlyAmount'] ?? ''), ENT_QUOTES) ?>">
          </div>
        </div>

        <!-- Live repayment summary -->
        <div class="alert alert-info mt-3 mb-0 py-2" id="repaySummary" style="display:none">
          <i class="bi bi-calculator me-2"></i>
          <span id="repaySummaryText"></span>
        </div>

      </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header fw-semibold" style="background:#0f4c75;color:#fff">
        <i class="bi bi-building me-2"></i>Bank Account to Credit
      </div>
      <div class="card-body p-4">
        <div class="alert alert-info py-2 small mb-3">
          <i class="bi bi-info-circle me-1"></i>
          Provide the bank account where the loan should be disbursed if approved.
        </div>

        <div class="row g-3">
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Bank Name <span class="text-danger">*</span></label>
            <select name="bank_name" class="form-select" required>
              <option value="">— Select bank —</option>
              <?php
              $banks = ['Access Bank','Citibank Nigeria','Ecobank Nigeria','Fidelity Bank',
                        'First Bank of Nigeria','First City Monument Bank (FCMB)','Guaranty Trust Bank (GTBank)',
                        'Heritage Bank','Keystone Bank','Polaris Bank','Providus Bank','Stanbic IBTC Bank',
                        'Standard Chartered Bank','Sterling Bank','SunTrust Bank','Union Bank of Nigeria',
                        'United Bank for Africa (UBA)','Unity Bank','Wema Bank','Zenith Bank',
                        'Kuda Bank','Opay','PalmPay','Moniepoint','VFD Microfinance Bank','Other'];
              $selBank = $old['bankName'] ?? '';
              foreach ($banks as $b): ?>
                <option value="<?= htmlspecialchars($b, ENT_QUOTES) ?>"
                        <?= $selBank === $b ? 'selected' : '' ?>>
                  <?= htmlspecialchars($b, ENT_QUOTES) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Account Number <span class="text-danger">*</span></label>
            <input type="text" name="account_number" class="form-control"
                   maxlength="10" pattern="\d{10}"
                   value="<?= htmlspecialchars($old['accountNumber'] ?? '', ENT_QUOTES) ?>"
                   placeholder="10-digit NUBAN" required
                   oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)">
            <div class="form-text">Must be exactly 10 digits.</div>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">Account Name <span class="text-danger">*</span></label>
            <input type="text" name="account_name" class="form-control"
                   value="<?= htmlspecialchars($old['accountName'] ?? '', ENT_QUOTES) ?>"
                   placeholder="As it appears on your bank statement" required>
          </div>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header fw-semibold bg-warning text-dark">
        <i class="bi bi-people-fill me-2"></i>Select Two Guarantors
      </div>
      <div class="card-body p-4">
        <div class="alert alert-warning py-2 small">
          <i class="bi bi-info-circle me-1"></i>
          Both guarantors must be active members. A member already guaranteeing another active loan is marked as <em>unavailable</em>.
          As a guarantor, you cannot apply for your own loan until the borrower fully repays.
        </div>

        <div class="row g-3">
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Guarantor 1 <span class="text-danger">*</span></label>
            <select name="guarantor1" class="form-select" required id="g1Select">
              <option value="">— Select member —</option>
              <?php foreach ($activeMembers as $m): ?>
                <?php $busy = in_array((int)$m['id'], $busyGuarantors); ?>
                <option value="<?= $m['id'] ?>"
                        <?= $busy ? 'disabled' : '' ?>
                        <?= ($old['guarantor1'] ?? '') == $m['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name'], ENT_QUOTES) ?>
                  (<?= htmlspecialchars($m['membership_id'], ENT_QUOTES) ?>)
                  <?= $busy ? ' — Unavailable' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label fw-semibold">Guarantor 2 <span class="text-danger">*</span></label>
            <select name="guarantor2" class="form-select" required id="g2Select">
              <option value="">— Select member —</option>
              <?php foreach ($activeMembers as $m): ?>
                <?php $busy = in_array((int)$m['id'], $busyGuarantors); ?>
                <option value="<?= $m['id'] ?>"
                        <?= $busy ? 'disabled' : '' ?>
                        <?= ($old['guarantor2'] ?? '') == $m['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name'], ENT_QUOTES) ?>
                  (<?= htmlspecialchars($m['membership_id'], ENT_QUOTES) ?>)
                  <?= $busy ? ' — Unavailable' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

      </div>
    </div>

    <div class="d-flex gap-2 justify-content-end">
      <a href="<?= BASE_URL ?>/pages/my_loans.php" class="btn btn-outline-secondary px-4">Cancel</a>
      <button type="submit" class="btn btn-primary px-5 fw-semibold">
        <i class="bi bi-send me-2"></i>Submit Application
      </button>
    </div>

  </form>
</div>

<script>
(function () {
  var amtInput    = document.querySelector('[name="amount"]');
  var periodInput = document.getElementById('repayPeriodInput');
  var monthlyHidden  = document.getElementById('monthlyInput');
  var monthlyDisplay = document.getElementById('monthlyDisplay');
  var summary     = document.getElementById('repaySummary');
  var summaryText = document.getElementById('repaySummaryText');

  function updateCalc() {
    var amt    = parseFloat(amtInput.value) || 0;
    var period = parseInt(periodInput.value) || 0;

    if (amt > 0 && period > 0) {
      var monthly = Math.ceil(amt / period); // round up to ensure full coverage
      monthlyHidden.value  = monthly;
      monthlyDisplay.value = '₦' + monthly.toLocaleString();

      var totalFees = 150 * period;
      summaryText.textContent =
        'Over ' + period + ' month(s): ₦' + monthly.toLocaleString() +
        ' principal + ₦150 fee = ₦' + (monthly + 150).toLocaleString() + '/month. ' +
        'Total fees: ₦' + totalFees.toLocaleString() + '.';
      summary.style.display = '';
    } else {
      monthlyHidden.value  = '';
      monthlyDisplay.value = '';
      summary.style.display = 'none';
    }
  }

  amtInput.addEventListener('input', updateCalc);
  periodInput.addEventListener('input', updateCalc);
  updateCalc(); // run on page load in case of form re-render with old values

  // Prevent same guarantor selection
  var g1 = document.getElementById('g1Select');
  var g2 = document.getElementById('g2Select');
  function syncGuarantors() {
    Array.from(g2.options).forEach(function(o) {
      o.disabled = (!o.disabled && g1.value && o.value === g1.value) || o.disabled;
    });
    Array.from(g1.options).forEach(function(o) {
      o.disabled = (!o.disabled && g2.value && o.value === g2.value) || o.disabled;
    });
  }
  g1.addEventListener('change', syncGuarantors);
  g2.addEventListener('change', syncGuarantors);
})();
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
