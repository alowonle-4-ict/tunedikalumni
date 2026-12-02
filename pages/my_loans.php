<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$userId = (int)$user['id'];
$db     = getDB();

require_once ROOT_PATH . '/includes/paystack.php';

$alumBankName   = getSetting('bank_name', '');
$alumAccNumber  = getSetting('account_number', '');
$alumAccName    = getSetting('account_name', '');
$psPublicKey    = getSetting('paystack_public_key', '');


// ── POST: Initiate Paystack loan repayment ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'repay_paystack') {
    verifyCsrf();
    $loanId    = (int)($_POST['loan_id'] ?? 0);
    $principal = (float)str_replace(',', '', $_POST['principal_amount'] ?? 0);

    $lStmt = $db->prepare("SELECT * FROM loans WHERE id = :id AND user_id = :uid AND status = 'active' LIMIT 1");
    $lStmt->execute([':id' => $loanId, ':uid' => $userId]);
    $loan = $lStmt->fetch();

    if (!$loan || $principal < 1) {
        setFlash('danger', 'Invalid repayment request.');
        redirect(BASE_URL . '/pages/my_loans.php');
    }

    $fee        = 150.00;
    $totalCharge = $principal + $fee;
    $reference  = generateReference();
    $callbackUrl = BASE_URL . '/pages/loan_repay_verify.php?reference=' . urlencode($reference);

    // Save pending repayment record
    $db->prepare(
        'INSERT INTO loan_repayments (loan_id, principal_amount, transaction_fee, total_paid,
                                     payment_date, method, reference, status)
         VALUES (:lid, :p, :f, :t, CURDATE(), "paystack", :ref, "pending")'
    )->execute([':lid' => $loanId, ':p' => $principal, ':f' => $fee, ':t' => $totalCharge, ':ref' => $reference]);

    $result = paystackInitialize($user['email'], $totalCharge, $reference, $callbackUrl);

    if ($result['ok']) {
        redirect($result['authorization_url']);
    }
    setFlash('danger', 'Could not connect to Paystack: ' . $result['error']);
    redirect(BASE_URL . '/pages/my_loans.php');
}

// ── POST: Offline receipt upload (AJAX — returns JSON) ────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'repay_offline') {
    header('Content-Type: application/json');

    if (!verifyCsrfSilent($_POST['csrf_token'] ?? '')) {
        echo json_encode(['ok' => false, 'msg' => 'Security check failed. Refresh and try again.']);
        exit;
    }

    $loanId    = (int)($_POST['loan_id'] ?? 0);
    $principal = (float)str_replace(',', '', $_POST['principal_amount'] ?? 0);
    $notes     = trim($_POST['notes'] ?? '');

    $lStmt = $db->prepare("SELECT * FROM loans WHERE id = :id AND user_id = :uid AND status = 'active' LIMIT 1");
    $lStmt->execute([':id' => $loanId, ':uid' => $userId]);
    $loan = $lStmt->fetch();

    if (!$loan) { echo json_encode(['ok' => false, 'msg' => 'Invalid or inactive loan.']); exit; }
    if ($principal < 1) { echo json_encode(['ok' => false, 'msg' => 'Amount must be at least ₦1.']); exit; }
    if (empty($_FILES['receipt']['name'])) { echo json_encode(['ok' => false, 'msg' => 'Please attach a receipt.']); exit; }

    $uploadDir = ROOT_PATH . '/assets/uploads/receipts/';
    $upload = validateAndSaveUpload($_FILES['receipt'], $uploadDir);
    if (!$upload['ok']) { echo json_encode(['ok' => false, 'msg' => $upload['error']]); exit; }

    $fee   = 150.00;
    $total = $principal + $fee;
    $ref   = generateReference();

    $db->prepare(
        'INSERT INTO loan_repayments (loan_id, principal_amount, transaction_fee, total_paid,
                                     payment_date, notes, method, reference, receipt_file, status)
         VALUES (:lid, :p, :f, :t, CURDATE(), :n, "offline", :ref, :file, "pending")'
    )->execute([
        ':lid' => $loanId, ':p' => $principal, ':f' => $fee, ':t' => $total,
        ':n'   => $notes ?: null, ':ref' => $ref, ':file' => $upload['filename'],
    ]);

    logAudit($userId, 'loan_repayment_offline_submitted',
        "Submitted offline repayment of " . formatCurrency($principal) . " for loan #{$loanId}");

    echo json_encode(['ok' => true, 'msg' => 'Receipt submitted. Your repayment will be confirmed by admin after verification.']);
    exit;
}

// ── Load member's loans ───────────────────────────────────────
$loansStmt = $db->prepare(
    'SELECT * FROM loans WHERE user_id = :uid ORDER BY created_at DESC'
);
$loansStmt->execute([':uid' => $userId]);
$myLoans = $loansStmt->fetchAll();

// Load guarantor requests for this user (pending)
$pendingGuarStmt = $db->prepare(
    "SELECT lg.*, l.amount, l.purpose, l.repayment_period, l.monthly_amount, l.status AS loan_status,
            u.first_name AS b_first, u.last_name AS b_last, m.membership_id
     FROM loan_guarantors lg
     JOIN loans l ON l.id = lg.loan_id
     JOIN users u ON u.id = l.user_id
     LEFT JOIN memberships m ON m.user_id = l.user_id
     WHERE lg.guarantor_user_id = :uid AND lg.status = 'pending'
       AND l.status = 'pending_guarantors'
     ORDER BY lg.created_at DESC"
);
$pendingGuarStmt->execute([':uid' => $userId]);
$pendingGuaranteeRequests = $pendingGuarStmt->fetchAll();

// Load loans I'm guaranteeing
$guaranteedStmt = $db->prepare(
    "SELECT lg.status AS my_status, l.*, u.first_name, u.last_name, m.membership_id
     FROM loan_guarantors lg
     JOIN loans l ON l.id = lg.loan_id
     JOIN users u ON u.id = l.user_id
     LEFT JOIN memberships m ON m.user_id = l.user_id
     WHERE lg.guarantor_user_id = :uid AND lg.status = 'accepted'
       AND l.status NOT IN ('rejected')
     ORDER BY l.created_at DESC"
);
$guaranteedStmt->execute([':uid' => $userId]);
$guaranteedLoans = $guaranteedStmt->fetchAll();

$pageTitle = 'My Loans';
$modals    = []; // collect repayment modals; rendered outside container to avoid Bootstrap focus-trap blink
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4">
  <?= renderFlash() ?>

  <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
      <h4 class="fw-bold mb-0"><i class="bi bi-bank me-2 text-primary"></i>My Loans</h4>
      <p class="text-muted small mb-0">Manage your loan applications and repayments.</p>
    </div>
    <?php
      $canApply = empty($user['is_demo'])
                  && !getUserActiveLoan($userId) && !isActiveGuarantor($userId)
                  && ($membership = getUserMembership($userId)) && $membership['status'] === 'active';
    ?>
    <?php if ($canApply): ?>
      <a href="<?= BASE_URL ?>/pages/loan_apply.php" class="btn btn-primary fw-semibold">
        <i class="bi bi-plus-circle me-2"></i>Apply for Loan
      </a>
    <?php endif; ?>
  </div>

  <!-- ── Pending Guarantor Requests ────────────────────────── -->
  <?php if (!empty($pendingGuaranteeRequests)): ?>
  <div class="card border-warning border-2 shadow-sm mb-4">
    <div class="card-header bg-warning text-dark fw-bold">
      <i class="bi bi-shield-exclamation me-2"></i>Guarantor Requests Awaiting Your Response
      <span class="badge bg-dark ms-2"><?= count($pendingGuaranteeRequests) ?></span>
    </div>
    <div class="list-group list-group-flush">
      <?php foreach ($pendingGuaranteeRequests as $req): ?>
      <div class="list-group-item">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <strong><?= htmlspecialchars($req['b_first'] . ' ' . $req['b_last'], ENT_QUOTES) ?></strong>
            <span class="text-muted small">(<?= htmlspecialchars($req['membership_id'] ?? '', ENT_QUOTES) ?>)</span>
            is requesting you as a guarantor for a
            <strong class="text-primary"><?= formatCurrency((float)$req['amount']) ?></strong> loan.
            <div class="small text-muted mt-1">
              <?= (int)$req['repayment_period'] ?> months · ₦<?= number_format((float)$req['monthly_amount'] + 150, 0) ?>/month (incl. fee)
            </div>
          </div>
          <a href="<?= BASE_URL ?>/pages/loan_guarantee.php?loan_id=<?= $req['loan_id'] ?>"
             class="btn btn-warning btn-sm fw-semibold">
            <i class="bi bi-reply me-1"></i>Respond
          </a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── My Loan Applications ──────────────────────────────── -->
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header fw-semibold bg-primary text-white">
      <i class="bi bi-file-earmark-text me-2"></i>My Loan Applications
    </div>

    <?php if (empty($myLoans)): ?>
      <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-inbox fs-1 d-block mb-3 opacity-25"></i>
        No loan applications yet.
        <?php if ($canApply): ?>
          <a href="<?= BASE_URL ?>/pages/loan_apply.php" class="d-block mt-2 fw-semibold">Apply now →</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <?php foreach ($myLoans as $loan): ?>
        <?php
          $guarantors  = getLoanGuarantors((int)$loan['id']);
          $repayments  = getLoanRepayments((int)$loan['id']);
          $balance     = loanBalance($loan);
          $pct         = $loan['amount'] > 0 ? min(100, round((float)$loan['total_repaid'] / (float)$loan['amount'] * 100)) : 0;
          $isActive    = $loan['status'] === 'active';
          $isCompleted = $loan['status'] === 'completed';
        ?>
      <div class="card border-0 border-bottom rounded-0 mb-0">
        <div class="card-body p-4">

          <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
            <div>
              <span class="badge <?= loanStatusBadgeClass($loan['status']) ?> mb-1">
                <?= loanStatusLabel($loan['status']) ?>
              </span>
              <h6 class="fw-bold mb-0 mt-1"><?= formatCurrency((float)$loan['amount']) ?></h6>
              <div class="text-muted small">Applied <?= formatDate($loan['created_at']) ?></div>
            </div>
            <div class="text-end small text-muted">
              <div><?= (int)$loan['repayment_period'] ?> month(s) ·
                   ₦<?= number_format((float)$loan['monthly_amount'] + 150, 0) ?>/month</div>
              <?php if (!$isCompleted && $loan['status'] !== 'rejected'): ?>
                <div class="fw-semibold text-dark">Balance: <?= formatCurrency($balance) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Purpose -->
          <p class="small text-muted mb-3">
            <i class="bi bi-chat-quote me-1"></i><?= nl2br(htmlspecialchars($loan['purpose'], ENT_QUOTES)) ?>
          </p>

          <!-- Guarantors status -->
          <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach ($guarantors as $g): ?>
              <span class="badge <?= $g['status'] === 'accepted' ? 'bg-success' : ($g['status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                <i class="bi bi-person me-1"></i>
                <?= htmlspecialchars($g['first_name'] . ' ' . $g['last_name'], ENT_QUOTES) ?>:
                <?= ucfirst($g['status']) ?>
              </span>
            <?php endforeach; ?>
          </div>

          <!-- Repayment progress bar (active/completed) -->
          <?php if (in_array($loan['status'], ['active', 'completed'])): ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between small mb-1">
              <span>Repaid: <?= formatCurrency((float)$loan['total_repaid']) ?></span>
              <span><?= $pct ?>%</span>
            </div>
            <div class="progress" style="height:10px;border-radius:6px">
              <div class="progress-bar <?= $isCompleted ? 'bg-success' : 'bg-primary' ?>"
                   style="width:<?= $pct ?>%;border-radius:6px"></div>
            </div>
          </div>
          <?php endif; ?>

          <!-- Admin notes -->
          <?php if (!empty($loan['admin_notes'])): ?>
            <div class="alert alert-secondary py-2 small mb-3">
              <i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($loan['admin_notes'], ENT_QUOTES) ?>
            </div>
          <?php endif; ?>

          <!-- Repayment button -->
          <?php if ($isActive): ?>
          <button class="btn btn-success btn-sm fw-semibold me-2"
                  data-bs-toggle="modal"
                  data-bs-target="#repayModal<?= $loan['id'] ?>">
            <i class="bi bi-cash-stack me-1"></i>Record Repayment
          </button>
          <?php endif; ?>

          <!-- Repayment history toggle -->
          <?php if (!empty($repayments)): ?>
          <button class="btn btn-outline-secondary btn-sm"
                  data-bs-toggle="collapse"
                  data-bs-target="#history<?= $loan['id'] ?>">
            <i class="bi bi-clock-history me-1"></i>
            Repayment History (<?= count($repayments) ?>)
          </button>

          <div class="collapse mt-3" id="history<?= $loan['id'] ?>">
            <div class="table-responsive">
              <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Date</th>
                    <th>Principal</th>
                    <th>Fee</th>
                    <th>Total</th>
                    <th>Method</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($repayments as $r): ?>
                  <tr class="<?= ($r['status'] ?? '') === 'pending' ? 'table-warning' : '' ?>">
                    <td><?= htmlspecialchars($r['payment_date'], ENT_QUOTES) ?></td>
                    <td><?= formatCurrency((float)$r['principal_amount']) ?></td>
                    <td>₦<?= number_format((float)$r['transaction_fee'], 0) ?></td>
                    <td class="fw-semibold"><?= formatCurrency((float)$r['total_paid']) ?></td>
                    <td>
                      <?php echo match($r['method'] ?? 'admin') {
                        'paystack' => '<span class="badge bg-primary">Online</span>',
                        'offline'  => '<span class="badge bg-warning text-dark">Bank Transfer</span>',
                        default    => '<span class="badge bg-secondary">Admin</span>',
                      }; ?>
                    </td>
                    <td>
                      <?php if (($r['status'] ?? 'confirmed') === 'pending'): ?>
                        <span class="badge bg-warning text-dark">Pending</span>
                      <?php else: ?>
                        <span class="badge bg-success">Confirmed</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
          <?php endif; ?>

        </div>
      </div>

      <?php
        // Collect modal HTML to render outside the container (prevents Bootstrap focus-trap blink)
        if ($isActive):
          $modals[] = ['id' => $loan['id'], 'balance' => $balance];
        endif;
      ?>

      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- ── Loans I'm Guaranteeing ────────────────────────────── -->
  <?php if (!empty($guaranteedLoans)): ?>
  <div class="card border-0 shadow-sm">
    <div class="card-header fw-semibold bg-secondary text-white">
      <i class="bi bi-shield-check me-2"></i>Loans I'm Guaranteeing
    </div>
    <div class="list-group list-group-flush">
      <?php foreach ($guaranteedLoans as $gl):
        $glBalance = loanBalance($gl);
        $glPct = $gl['amount'] > 0 ? min(100, round((float)$gl['total_repaid'] / (float)$gl['amount'] * 100)) : 0;
      ?>
      <div class="list-group-item py-3 px-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
          <div>
            <strong><?= htmlspecialchars($gl['first_name'] . ' ' . $gl['last_name'], ENT_QUOTES) ?></strong>
            <span class="text-muted small">(<?= htmlspecialchars($gl['membership_id'] ?? '', ENT_QUOTES) ?>)</span>
            <span class="badge <?= loanStatusBadgeClass($gl['status']) ?> ms-2"><?= loanStatusLabel($gl['status']) ?></span>
          </div>
          <div class="text-end small">
            <div class="fw-semibold text-primary"><?= formatCurrency((float)$gl['amount']) ?></div>
            <?php if ($gl['status'] !== 'completed'): ?>
              <div class="text-muted">Balance: <?= formatCurrency($glBalance) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <?php if (in_array($gl['status'], ['active', 'completed'])): ?>
        <div class="mt-2">
          <div class="progress" style="height:6px;border-radius:4px">
            <div class="progress-bar <?= $gl['status'] === 'completed' ? 'bg-success' : 'bg-primary' ?>"
                 style="width:<?= $glPct ?>%;border-radius:4px"></div>
          </div>
          <div class="small text-muted mt-1"><?= $glPct ?>% repaid</div>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- ── Repayment modals — rendered at body level to avoid Bootstrap focus-trap blink ── -->
<?php foreach ($modals as $m): ?>
<div class="modal fade" id="repayModal<?= $m['id'] ?>" tabindex="-1" aria-modal="true" role="dialog">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h6 class="modal-title fw-bold"><i class="bi bi-cash-stack me-2"></i>Loan Repayment</h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pb-2">

        <div class="alert alert-success py-2 small mb-3">
          <i class="bi bi-info-circle me-1"></i>
          Outstanding balance: <strong><?= formatCurrency($m['balance']) ?></strong>
          &nbsp;·&nbsp; A ₦150 transaction fee is added per repayment.
          You may pay any amount — partial, extra, or the full balance.
        </div>

        <!-- Amount input shared by both tabs -->
        <div class="mb-3">
          <label class="form-label fw-semibold">Amount to Repay (₦) <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text">₦</span>
            <input type="number" id="repayAmt<?= $m['id'] ?>" class="form-control repay-amt-input"
                   min="1" max="<?= $m['balance'] ?>" step="0.01"
                   placeholder="Enter principal amount" required>
          </div>
          <div class="form-text repay-total-preview<?= $m['id'] ?>"></div>
        </div>

        <!-- Method tabs -->
        <ul class="nav nav-tabs mb-3" role="tablist">
          <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab"
                    data-bs-target="#tabOnline<?= $m['id'] ?>" type="button">
              <i class="bi bi-credit-card-fill me-1 text-primary"></i>Pay Online (Paystack)
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab"
                    data-bs-target="#tabOffline<?= $m['id'] ?>" type="button">
              <i class="bi bi-bank me-1 text-warning"></i>Bank Transfer (Offline)
            </button>
          </li>
        </ul>

        <div class="tab-content">

          <!-- ── Online tab ── -->
          <div class="tab-pane fade show active" id="tabOnline<?= $m['id'] ?>">
            <form method="POST" id="psForm<?= $m['id'] ?>">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="repay_paystack">
              <input type="hidden" name="loan_id" value="<?= $m['id'] ?>">
              <input type="hidden" name="principal_amount" class="ps-amt-field" value="">
            </form>
            <div class="text-center py-3">
              <p class="small text-muted mb-3">
                Pay securely via card, bank transfer or USSD through Paystack.<br>
                You will be redirected to Paystack to complete payment.
              </p>
              <button type="button" class="btn btn-primary fw-semibold px-5"
                      onclick="submitPaystack(<?= $m['id'] ?>)">
                <i class="bi bi-shield-lock me-2"></i>Pay with Paystack
              </button>
            </div>
          </div>

          <!-- ── Offline tab ── -->
          <div class="tab-pane fade" id="tabOffline<?= $m['id'] ?>">
            <?php if ($alumBankName): ?>
            <div class="card border-0 bg-light p-3 mb-3 rounded">
              <p class="fw-semibold mb-2 small text-muted text-uppercase">Alumni Account — Transfer To:</p>
              <div class="d-flex flex-wrap gap-4">
                <div>
                  <div class="small text-muted">Bank</div>
                  <div class="fw-bold"><?= htmlspecialchars($alumBankName, ENT_QUOTES) ?></div>
                </div>
                <div>
                  <div class="small text-muted">Account Number</div>
                  <div class="fw-bold font-monospace fs-5"><?= htmlspecialchars($alumAccNumber, ENT_QUOTES) ?></div>
                </div>
                <div>
                  <div class="small text-muted">Account Name</div>
                  <div class="fw-bold"><?= htmlspecialchars($alumAccName, ENT_QUOTES) ?></div>
                </div>
              </div>
              <div class="mt-2 small text-danger fw-semibold">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Use your name + "Loan Repayment" as the narration/description when transferring.
              </div>
            </div>
            <?php else: ?>
            <div class="alert alert-warning small">Bank account details not configured. Contact admin.</div>
            <?php endif; ?>

            <form class="offline-repay-form" data-loan-id="<?= $m['id'] ?>" enctype="multipart/form-data">
              <input type="hidden" name="action" value="repay_offline">
              <input type="hidden" name="loan_id" value="<?= $m['id'] ?>">
              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
              <input type="hidden" name="principal_amount" class="offline-amt-field" value="">

              <div class="repay-error-off alert alert-danger py-2 small mb-3" style="display:none"></div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Upload Transfer Receipt <span class="text-danger">*</span></label>
                <input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>
                <div class="form-text">JPG, PNG or PDF. Max 2MB.</div>
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Notes (optional)</label>
                <input type="text" name="notes" class="form-control"
                       placeholder="e.g. Transfer ref: 1234567890">
              </div>
              <button type="submit" class="btn btn-warning fw-semibold w-100 offline-submit-btn">
                <i class="bi bi-upload me-2"></i>Submit Receipt for Verification
              </button>
            </form>
          </div>

        </div><!-- /tab-content -->
      </div>
      <div class="modal-footer pt-2">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php endforeach; ?>

<script>
// Sync amount input to hidden fields in both tabs
document.querySelectorAll('.repay-amt-input').forEach(function (inp) {
  inp.addEventListener('input', function () {
    var modal   = inp.closest('.modal');
    var val     = parseFloat(inp.value) || 0;
    var preview = modal.querySelector('[class^="repay-total-preview"]') ||
                  modal.querySelector('[class*="repay-total-preview"]');
    if (preview) {
      preview.textContent = val > 0
        ? 'Total charged: ₦' + (val + 150).toLocaleString('en-NG', {minimumFractionDigits:2}) + ' (incl. ₦150 fee)'
        : '';
    }
    modal.querySelectorAll('.ps-amt-field, .offline-amt-field').forEach(function (f) { f.value = val; });
  });
});

// Paystack: validate amount then submit the hidden form
function submitPaystack(loanId) {
  var modal    = document.getElementById('repayModal' + loanId);
  var amtInput = document.getElementById('repayAmt' + loanId);
  var psForm   = document.getElementById('psForm' + loanId);
  var val      = parseFloat(amtInput.value) || 0;

  if (val < 1) { amtInput.focus(); amtInput.reportValidity(); return; }

  // Sync value and submit the real form (full-page POST → Paystack redirect)
  psForm.querySelector('.ps-amt-field').value = val;
  psForm.submit();
}

// Offline: AJAX submit with receipt file
document.querySelectorAll('.offline-repay-form').forEach(function (form) {
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var loanId  = form.dataset.loanId;
    var amtInput = document.getElementById('repayAmt' + loanId);
    var val      = parseFloat(amtInput.value) || 0;
    if (val < 1) { amtInput.focus(); amtInput.reportValidity(); return; }

    form.querySelector('.offline-amt-field').value = val;

    var btn    = form.querySelector('.offline-submit-btn');
    var errBox = form.querySelector('.repay-error-off');
    var data   = new FormData(form);

    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Uploading…';
    errBox.style.display = 'none';

    fetch(window.location.href, { method: 'POST', body: data })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok) {
          bootstrap.Modal.getInstance(form.closest('.modal')).hide();
          setTimeout(function () { window.location.reload(); }, 300);
        } else {
          errBox.textContent   = res.msg;
          errBox.style.display = '';
          btn.disabled         = false;
          btn.innerHTML        = '<i class="bi bi-upload me-2"></i>Submit Receipt for Verification';
        }
      })
      .catch(function () {
        errBox.textContent   = 'Network error. Please try again.';
        errBox.style.display = '';
        btn.disabled         = false;
        btn.innerHTML        = '<i class="bi bi-upload me-2"></i>Submit Receipt for Verification';
      });
  });
});
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
