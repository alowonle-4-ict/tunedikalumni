<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$userId    = (int)currentUser()['id'];
$paymentId = (int)($_GET['id'] ?? 0);

if ($paymentId <= 0) {
    setFlash('danger', 'Invalid receipt.');
    redirect(BASE_URL . '/pages/payments.php');
}

$db   = getDB();

// Load the payment — members can only view their own; admin/financial can view any
$stmt = $db->prepare(
    'SELECT p.*,
            u.first_name, u.last_name, u.email, u.phone, u.state, u.country,
            m.membership_id, m.membership_start_date, m.membership_expiry_date,
            a.first_name AS approver_first, a.last_name AS approver_last
     FROM payments p
     JOIN users u ON u.id = p.user_id
     LEFT JOIN memberships m ON m.user_id = p.user_id
     LEFT JOIN users a ON a.id = p.approved_by
     WHERE p.id = :pid
     LIMIT 1'
);
$stmt->execute([':pid' => $paymentId]);
$payment = $stmt->fetch();

if (!$payment) {
    setFlash('danger', 'Receipt not found.');
    redirect(BASE_URL . '/pages/payments.php');
}

// Access control: member can only see their own receipt
$isAdmin = in_array(currentUser()['role'], ['admin', 'financial_secretary'], true);
if (!$isAdmin && (int)$payment['user_id'] !== $userId) {
    setFlash('danger', 'You do not have permission to view this receipt.');
    redirect(BASE_URL . '/pages/payments.php');
}

// Only show receipts for successful payments
if ($payment['status'] !== 'success') {
    setFlash('warning', 'A receipt is only available for successful payments.');
    redirect(BASE_URL . '/pages/payments.php');
}

$siteName = getSetting('site_name', 'TUNEDIK Alumni');
$siteEmail = getSetting('site_email', '');
$sitePhone = getSetting('site_phone', '');
$siteAddress = getSetting('site_address', '');
$logoFile  = getSetting('logo');
$logoSrc   = $logoFile
    ? BASE_URL . '/assets/uploads/logo/' . htmlspecialchars($logoFile, ENT_QUOTES)
    : null;

$receiptNo  = 'RCP-' . str_pad($payment['id'], 6, '0', STR_PAD_LEFT);
$memberName = htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name'], ENT_QUOTES);
$methodLabel = [
    'paystack'      => 'Paystack (Online)',
    'offline'       => 'Offline Bank Transfer',
    'bank_transfer' => 'Bank Transfer',
    'cash'          => 'Cash',
    'cheque'        => 'Cheque',
    'manual'        => 'Manual Entry',
][$payment['method']] ?? ucfirst($payment['method']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Receipt <?= $receiptNo ?> — <?= htmlspecialchars($siteName, ENT_QUOTES) ?></title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 13px; color: #1a1a1a; background: #f0f0f0; }

    .page { max-width: 720px; margin: 30px auto; background: #fff; padding: 0; box-shadow: 0 2px 16px rgba(0,0,0,.12); }

    /* Header */
    .receipt-header { background: #0d3b6e; color: #fff; padding: 28px 36px; display: flex; justify-content: space-between; align-items: center; }
    .receipt-header .org-name { font-size: 20px; font-weight: 700; }
    .receipt-header .org-meta { font-size: 11px; opacity: .8; margin-top: 4px; }
    .receipt-header .logo img { max-height: 56px; max-width: 120px; object-fit: contain; }
    .receipt-title-bar { background: #1a5fa8; color: #fff; padding: 10px 36px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; }
    .receipt-title-bar .title { font-size: 16px; font-weight: 700; letter-spacing: .5px; }

    /* Body */
    .receipt-body { padding: 28px 36px; }
    .section { margin-bottom: 22px; }
    .section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #1a5fa8; border-bottom: 2px solid #1a5fa8; padding-bottom: 4px; margin-bottom: 12px; }

    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 20px; }
    .info-item .label { font-size: 10px; text-transform: uppercase; color: #888; letter-spacing: .5px; }
    .info-item .value { font-size: 13px; font-weight: 600; color: #111; margin-top: 1px; }

    .amount-box { background: #f0f7ff; border: 2px solid #1a5fa8; border-radius: 8px; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; margin: 20px 0; }
    .amount-box .amount-label { font-size: 13px; color: #555; }
    .amount-box .amount-value { font-size: 28px; font-weight: 800; color: #0d3b6e; }

    .badge-success { background: #d1fae5; color: #065f46; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; display: inline-block; }

    /* Footer */
    .receipt-footer { background: #f8f9fa; border-top: 1px solid #e9ecef; padding: 16px 36px; display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #888; }
    .signature-block { text-align: right; }
    .signature-block .sig-name { font-weight: 700; color: #333; font-size: 12px; }

    /* Print actions — hide when printing */
    .print-actions { text-align: center; padding: 20px; background: #f0f0f0; }
    .print-actions button, .print-actions a { margin: 0 6px; padding: 8px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; text-decoration: none; display: inline-block; }
    .btn-print { background: #0d3b6e; color: #fff; }
    .btn-back  { background: #fff; color: #333; border: 1px solid #ccc !important; }

    @media print {
      body { background: #fff; }
      .page { box-shadow: none; margin: 0; max-width: 100%; }
      .print-actions { display: none; }
    }
  </style>
</head>
<body>

<div class="print-actions">
  <a href="javascript:history.back()" class="btn-back">← Back</a>
  <button class="btn-print" onclick="window.print()">🖨 Print / Save as PDF</button>
</div>

<div class="page">

  <!-- Header -->
  <div class="receipt-header">
    <div>
      <div class="org-name"><?= htmlspecialchars($siteName, ENT_QUOTES) ?></div>
      <div class="org-meta">
        <?php if ($siteEmail): ?><?= htmlspecialchars($siteEmail, ENT_QUOTES) ?> &nbsp;|&nbsp; <?php endif; ?>
        <?php if ($sitePhone): ?><?= htmlspecialchars($sitePhone, ENT_QUOTES) ?> &nbsp;|&nbsp; <?php endif; ?>
        <?= htmlspecialchars($siteAddress ?: 'Nigeria', ENT_QUOTES) ?>
      </div>
    </div>
    <?php if ($logoSrc): ?>
      <div class="logo"><img src="<?= $logoSrc ?>" alt="Logo"></div>
    <?php endif; ?>
  </div>

  <div class="receipt-title-bar">
    <span class="title">OFFICIAL RECEIPT</span>
    <span>Receipt No: <strong><?= $receiptNo ?></strong></span>
  </div>

  <!-- Body -->
  <div class="receipt-body">

    <!-- Amount -->
    <div class="amount-box">
      <div>
        <div class="amount-label">Amount Paid</div>
        <span class="badge-success">✓ Payment Successful</span>
      </div>
      <div class="amount-value"><?= formatCurrency((float)$payment['amount']) ?></div>
    </div>

    <!-- Member Details -->
    <div class="section">
      <div class="section-title">Member Information</div>
      <div class="info-grid">
        <div class="info-item">
          <div class="label">Full Name</div>
          <div class="value"><?= $memberName ?></div>
        </div>
        <?php if ($payment['membership_id']): ?>
        <div class="info-item">
          <div class="label">Membership ID</div>
          <div class="value"><?= htmlspecialchars($payment['membership_id'], ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
        <div class="info-item">
          <div class="label">Email</div>
          <div class="value"><?= htmlspecialchars($payment['email'], ENT_QUOTES) ?></div>
        </div>
        <?php if ($payment['phone']): ?>
        <div class="info-item">
          <div class="label">Phone</div>
          <div class="value"><?= htmlspecialchars($payment['phone'], ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($payment['state']): ?>
        <div class="info-item">
          <div class="label">State</div>
          <div class="value"><?= htmlspecialchars($payment['state'] . ($payment['country'] && $payment['country'] !== 'Nigeria' ? ', ' . $payment['country'] : ''), ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Payment Details -->
    <div class="section">
      <div class="section-title">Payment Details</div>
      <div class="info-grid">
        <div class="info-item">
          <div class="label">Payment Date</div>
          <div class="value"><?= formatDate($payment['approved_at'] ?? $payment['created_at']) ?></div>
        </div>
        <div class="info-item">
          <div class="label">Payment Method</div>
          <div class="value"><?= htmlspecialchars($methodLabel, ENT_QUOTES) ?></div>
        </div>
        <?php if ($payment['reference']): ?>
        <div class="info-item">
          <div class="label">Reference</div>
          <div class="value" style="font-family:monospace;font-size:11px"><?= htmlspecialchars($payment['reference'], ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($payment['paystack_reference']): ?>
        <div class="info-item">
          <div class="label">Paystack Reference</div>
          <div class="value" style="font-family:monospace;font-size:11px"><?= htmlspecialchars($payment['paystack_reference'], ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($payment['approved_by'] && $payment['approver_first']): ?>
        <div class="info-item">
          <div class="label">Verified By</div>
          <div class="value"><?= htmlspecialchars($payment['approver_first'] . ' ' . $payment['approver_last'], ENT_QUOTES) ?></div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Membership Period -->
    <?php if ($payment['membership_start_date'] && $payment['membership_expiry_date']): ?>
    <div class="section">
      <div class="section-title">Membership Period</div>
      <div class="info-grid">
        <div class="info-item">
          <div class="label">Start Date</div>
          <div class="value"><?= formatDate($payment['membership_start_date']) ?></div>
        </div>
        <div class="info-item">
          <div class="label">Expiry Date</div>
          <div class="value"><?= formatDate($payment['membership_expiry_date']) ?></div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($payment['notes']): ?>
    <div class="section">
      <div class="section-title">Notes</div>
      <p style="color:#555"><?= htmlspecialchars($payment['notes'], ENT_QUOTES) ?></p>
    </div>
    <?php endif; ?>

  </div><!-- /receipt-body -->

  <!-- Footer -->
  <div class="receipt-footer">
    <div>
      <div>Generated on <?= date('d M Y \a\t H:i') ?></div>
      <div style="margin-top:3px">This is an official receipt of <?= htmlspecialchars($siteName, ENT_QUOTES) ?>.</div>
    </div>
    <div class="signature-block">
      <div style="border-top:1px solid #999;padding-top:4px;min-width:120px;text-align:center">
        <div class="sig-name">
          <?= $payment['approver_first']
              ? htmlspecialchars($payment['approver_first'] . ' ' . $payment['approver_last'], ENT_QUOTES)
              : htmlspecialchars($siteName, ENT_QUOTES) ?>
        </div>
        <div style="font-size:10px;color:#888">Authorised Signatory</div>
      </div>
    </div>
  </div>

</div><!-- /page -->

</body>
</html>
