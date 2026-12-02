<?php
require_once dirname(__DIR__) . '/config/app.php';
requireAdmin();
ensureDuesSchema();

$pageTitle = 'System Settings';
$activeNav = 'settings';

// ── POST handling before any HTML output so redirect() exits cleanly ──
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $section = $_POST['section'] ?? '';

    // ── Branding ─────────────────────────────────────────
    if ($section === 'branding') {
        updateSetting('site_name',     trim($_POST['site_name']     ?? ''));
        updateSetting('site_email',    trim($_POST['site_email']    ?? ''));
        updateSetting('site_phone',    trim($_POST['site_phone']    ?? ''));
        updateSetting('site_address',  trim($_POST['site_address']  ?? ''));
        updateSetting('developer_url', trim($_POST['developer_url'] ?? ''));

        // Logo upload
        if (!empty($_FILES['logo']['name'])) {
            $up = validateAndSaveUpload($_FILES['logo'], ROOT_PATH . '/assets/uploads/logo/');
            if ($up['ok']) {
                // Delete old logo
                $old = getSetting('logo');
                if ($old) @unlink(ROOT_PATH . '/assets/uploads/logo/' . $old);
                updateSetting('logo', $up['filename']);
            } else {
                $errors[] = 'Logo: ' . $up['error'];
            }
        }

        // Favicon upload
        if (!empty($_FILES['favicon']['name'])) {
            $up = validateAndSaveUpload($_FILES['favicon'], ROOT_PATH . '/assets/uploads/favicon/');
            if ($up['ok']) {
                $old = getSetting('favicon');
                if ($old) @unlink(ROOT_PATH . '/assets/uploads/favicon/' . $old);
                updateSetting('favicon', $up['filename']);
            } else {
                $errors[] = 'Favicon: ' . $up['error'];
            }
        }

        if (empty($errors)) {
            setFlash('success', 'Branding settings saved.');
            redirect(BASE_URL . '/admin/settings.php#branding');
        }
    }

    // ── Social Links ──────────────────────────────────────
    if ($section === 'social') {
        updateSetting('facebook_url',  trim($_POST['facebook_url']  ?? ''));
        updateSetting('twitter_url',   trim($_POST['twitter_url']   ?? ''));
        updateSetting('instagram_url', trim($_POST['instagram_url'] ?? ''));
        updateSetting('linkedin_url',  trim($_POST['linkedin_url']  ?? ''));
        updateSetting('whatsapp_number', trim($_POST['whatsapp_number'] ?? ''));
        updateSetting('whatsapp_group_link', trim($_POST['whatsapp_group_link'] ?? ''));
        setFlash('success', 'Social & WhatsApp settings saved.');
        redirect(BASE_URL . '/admin/settings.php#social');
    }

    // ── Homepage Welcome Popup ────────────────────────────
    if ($section === 'popup') {
        updateSetting('welcome_popup_enabled', isset($_POST['welcome_popup_enabled']) ? '1' : '0');
        updateSetting('welcome_popup_title',   trim($_POST['welcome_popup_title']   ?? ''));
        updateSetting('welcome_popup_content', trim($_POST['welcome_popup_content'] ?? ''));
        setFlash('success', 'Welcome popup settings saved.');
        redirect(BASE_URL . '/admin/settings.php#popup');
    }

    // ── Payment Config ────────────────────────────────────
    if ($section === 'payment') {
        updateSetting('paystack_public_key', trim($_POST['paystack_public_key'] ?? ''));
        updateSetting('paystack_secret_key', trim($_POST['paystack_secret_key'] ?? ''));
        updateSetting('bank_name',     trim($_POST['bank_name']     ?? ''));
        updateSetting('account_number', trim($_POST['account_number'] ?? ''));
        updateSetting('account_name',  trim($_POST['account_name']  ?? ''));
        updateSetting('registration_fee', trim($_POST['registration_fee'] ?? '5000'));
        updateSetting('dues_monthly',     trim($_POST['dues_monthly']     ?? '1000'));
        updateSetting('enable_paystack_payment', isset($_POST['enable_paystack_payment']) ? '1' : '0');
        updateSetting('enable_offline_payment',  isset($_POST['enable_offline_payment'])  ? '1' : '0');
        setFlash('success', 'Payment settings saved.');
        redirect(BASE_URL . '/admin/settings.php#payment');
    }

    // ── ID Card ──────────────────────────────────────────
    if ($section === 'idcard') {
        updateSetting('id_card_back_content', trim($_POST['id_card_back_content'] ?? ''));
        // President signature upload
        if (!empty($_FILES['president_signature']['name'])) {
            $destDir = ROOT_PATH . '/assets/uploads/signatures/';
            if (!is_dir($destDir)) mkdir($destDir, 0755, true);
            $up = validateAndSaveUpload($_FILES['president_signature'], $destDir);
            if ($up['ok']) {
                $old = getSetting('president_signature');
                if ($old) @unlink($destDir . $old);
                updateSetting('president_signature', $up['filename']);
            } else {
                $errors[] = 'Signature: ' . $up['error'];
            }
        }
        if (empty($errors)) {
            setFlash('success', 'ID Card settings saved.');
            redirect(BASE_URL . '/admin/settings.php#idcard');
        }
    }

    // ── Documents ────────────────────────────────────────
    if ($section === 'documents') {
        if (!empty($_FILES['constitution_pdf']['name'])) {
            $destDir = ROOT_PATH . '/assets/uploads/constitution/';
            $up = validateAndSaveUpload($_FILES['constitution_pdf'], $destDir);
            if ($up['ok']) {
                // Delete old constitution file
                $old = getSetting('constitution_pdf');
                if ($old) @unlink(ROOT_PATH . '/assets/uploads/constitution/' . $old);
                updateSetting('constitution_pdf', $up['filename']);
                setFlash('success', 'Alumni Constitution uploaded successfully.');
            } else {
                $errors[] = 'Constitution: ' . $up['error'];
            }
        } else {
            setFlash('danger', 'Please select a PDF file to upload.');
        }
        if (empty($errors)) {
            redirect(BASE_URL . '/admin/settings.php#documents');
        }
    }

    // ── Member Access ─────────────────────────────────────
    if ($section === 'member_access') {
        updateSetting('allow_unpaid_election_apply',   isset($_POST['allow_unpaid_election_apply'])   ? '1' : '0');
        updateSetting('allow_unpaid_vote',             isset($_POST['allow_unpaid_vote'])             ? '1' : '0');
        updateSetting('allow_unpaid_committee_assign', isset($_POST['allow_unpaid_committee_assign']) ? '1' : '0');
        updateSetting('allow_member_nominations',      isset($_POST['allow_member_nominations'])      ? '1' : '0');
        updateSetting('require_email_verification',    isset($_POST['require_email_verification'])    ? '1' : '0');
        updateSetting('recaptcha_site_key',   trim($_POST['recaptcha_site_key']   ?? ''));
        updateSetting('recaptcha_secret_key', trim($_POST['recaptcha_secret_key'] ?? ''));
        setFlash('success', 'Member access settings saved.');
        redirect(BASE_URL . '/admin/settings.php#member_access');
    }

    // ── SMTP ─────────────────────────────────────────────
    if ($section === 'smtp') {
        updateSetting('smtp_host',       trim($_POST['smtp_host']       ?? ''));
        updateSetting('smtp_port',       trim($_POST['smtp_port']       ?? '587'));
        updateSetting('smtp_username',   trim($_POST['smtp_username']   ?? ''));
        updateSetting('smtp_from_email', trim($_POST['smtp_from_email'] ?? ''));
        updateSetting('smtp_from_name',  trim($_POST['smtp_from_name']  ?? ''));
        updateSetting('smtp_encryption', trim($_POST['smtp_encryption'] ?? 'tls'));
        // Only update password if provided (avoid clearing it)
        if (!empty($_POST['smtp_password'])) {
            updateSetting('smtp_password', $_POST['smtp_password']);
        }
        if (!empty($_POST['cron_key'])) {
            updateSetting('cron_key', trim($_POST['cron_key']));
        }
        setFlash('success', 'SMTP email settings saved.');
        redirect(BASE_URL . '/admin/settings.php#smtp');
    }

    // ── Danger Zone: wipe all non-admin users + all payments ──
    if ($section === 'danger_reset') {
        $confirmPhrase = trim($_POST['confirm_phrase'] ?? '');
        if ($confirmPhrase !== 'RESET ALL DATA') {
            setFlash('danger', 'Confirmation phrase did not match. Nothing was deleted.');
            redirect(BASE_URL . '/admin/settings.php#danger');
        }

        $resetDb = getDB();
        $targets = $resetDb->query("SELECT id, email, profile_picture FROM users WHERE role <> 'admin'")->fetchAll();

        try {
            $resetDb->beginTransaction();

            foreach ($targets as $t) {
                cascadeDeleteUserData($resetDb, (int)$t['id'], (string)($t['email'] ?? ''), $t['profile_picture'] ?? null);
            }
            $resetDb->exec("DELETE FROM users WHERE role <> 'admin'");
            // Explicit sweep so "all payments" is genuinely all, even any stray rows tied to admin accounts
            $resetDb->exec('DELETE FROM payments');

            $resetDb->commit();

            $count = count($targets);
            auditLog('bulk_reset', "Reset: deleted {$count} non-admin users and all payments");
            setFlash('success', "Reset complete — {$count} user(s) and all payment records were permanently deleted.");
        } catch (\PDOException $e) {
            $resetDb->rollBack();
            error_log('Danger zone reset error: ' . $e->getMessage());
            setFlash('danger', 'An error occurred during the reset. No data was deleted.');
        }

        redirect(BASE_URL . '/admin/settings.php#danger');
    }
}

$s = []; // pull all current settings into a helper array
foreach (['site_name','site_email','site_phone','site_address','logo','favicon','developer_url',
          'facebook_url','twitter_url','instagram_url','linkedin_url','whatsapp_number','whatsapp_group_link',
          'paystack_public_key','paystack_secret_key','bank_name','account_number','account_name','registration_fee','dues_monthly',
          'smtp_host','smtp_port','smtp_username','smtp_password','smtp_from_email','smtp_from_name','smtp_encryption','cron_key',
          'constitution_pdf','id_card_back_content','president_signature',
          'welcome_popup_enabled','welcome_popup_title','welcome_popup_content',
          'allow_unpaid_election_apply','allow_unpaid_vote','allow_unpaid_committee_assign','allow_member_nominations',
          'require_email_verification','recaptcha_site_key','recaptcha_secret_key'] as $key) {
    $s[$key] = getSetting($key);
}
$s['enable_paystack_payment'] = getSetting('enable_paystack_payment', '1');
$s['enable_offline_payment']  = getSetting('enable_offline_payment', '1');

$logoSrc    = $s['logo']    ? BASE_URL . '/assets/uploads/logo/'    . htmlspecialchars($s['logo'],    ENT_QUOTES) : null;
$faviconSrc = $s['favicon'] ? BASE_URL . '/assets/uploads/favicon/' . htmlspecialchars($s['favicon'], ENT_QUOTES) : null;

require_once __DIR__ . '/includes/admin_header.php';
?>

<h4 class="fw-bold mb-4"><i class="bi bi-gear-fill me-2"></i>System Settings</h4>

<?= renderFlash() ?>
<?php if ($errors): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert" style="margin-bottom: 2rem; border-radius: 12px; border-left: 5px solid #dc3545; box-shadow: 0 4px 16px rgba(220, 53, 69, 0.2);">
    <div style="display: flex; align-items: flex-start; gap: 12px;">
      <i class="bi bi-exclamation-circle-fill" style="flex-shrink: 0; font-size: 1.2rem; margin-top: 2px;"></i>
      <div style="flex-grow: 1;">
        <strong style="display: block; margin-bottom: 8px;">Unable to save settings:</strong>
        <?php foreach ($errors as $e): ?><div style="margin: 4px 0; font-size: 0.95rem;">• <?= htmlspecialchars($e, ENT_QUOTES) ?></div><?php endforeach; ?>
      </div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<!-- ── Tabs ───────────────────────────────────────────── -->
<ul class="nav nav-tabs mb-4" id="settingsTabs">
  <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#branding">Branding</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#social">Social & WhatsApp</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#payment">Payments</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#smtp">Email (SMTP)</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#documents">
    <i class="bi bi-file-earmark-pdf me-1 text-danger"></i>Documents
  </a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#popup">
    <i class="bi bi-window-stack me-1 text-warning"></i>Welcome Popup
  </a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#idcard">
    <i class="bi bi-person-badge me-1 text-primary"></i>ID Card
  </a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#member_access">
    <i class="bi bi-shield-lock me-1 text-success"></i>Member Access
  </a></li>
  <li class="nav-item"><a class="nav-link text-danger" data-bs-toggle="tab" href="#danger">
    <i class="bi bi-exclamation-triangle-fill me-1"></i>Danger Zone
  </a></li>
</ul>

<div class="tab-content">

  <!-- ── Branding Tab ──────────────────────────────────── -->
  <div class="tab-pane fade show active" id="branding">
    <div class="card">
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="branding">
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Site Name</label>
              <input type="text" name="site_name" class="form-control"
                     value="<?= htmlspecialchars($s['site_name'], ENT_QUOTES) ?>" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Contact Email</label>
              <input type="email" name="site_email" class="form-control"
                     value="<?= htmlspecialchars($s['site_email'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Phone Number</label>
              <input type="text" name="site_phone" class="form-control"
                     value="<?= htmlspecialchars($s['site_phone'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Address</label>
              <input type="text" name="site_address" class="form-control"
                     value="<?= htmlspecialchars($s['site_address'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Developer Website URL</label>
              <input type="url" name="developer_url" class="form-control"
                     value="<?= htmlspecialchars($s['developer_url'], ENT_QUOTES) ?>"
                     placeholder="https://yourdomain.com">
              <div class="form-text">Shown as a link on "Developed by TUNEDIK IT TEAM" in the footer. Leave blank to show plain text.</div>
            </div>
            <div class="col-12 col-md-6"><!-- spacer --></div>

            <!-- Logo -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Site Logo</label>
              <input type="file" name="logo" id="logo-upload" class="form-control"
                     accept="image/jpeg,image/png,image/gif">
              <div class="form-text">JPG, PNG, GIF. Recommended: 200×60 px.</div>
              <?php if ($logoSrc): ?>
                <img id="logo-preview" src="<?= $logoSrc ?>" alt="Logo" height="40" class="mt-2 border rounded p-1 bg-light">
              <?php else: ?>
                <img id="logo-preview" src="" alt="" height="40" class="mt-2 border rounded p-1 bg-light" style="display:none">
              <?php endif; ?>
            </div>

            <!-- Favicon -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Favicon</label>
              <input type="file" name="favicon" id="favicon-upload" class="form-control"
                     accept="image/jpeg,image/png,image/gif,image/x-icon">
              <div class="form-text">PNG or ICO. Recommended: 32×32 px.</div>
              <?php if ($faviconSrc): ?>
                <img id="favicon-preview" src="<?= $faviconSrc ?>" alt="Favicon" height="32" class="mt-2">
              <?php else: ?>
                <img id="favicon-preview" src="" alt="" height="32" class="mt-2" style="display:none">
              <?php endif; ?>
            </div>

            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save Branding
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Social Tab ────────────────────────────────────── -->
  <div class="tab-pane fade" id="social">
    <div class="card">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="social">
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold"><i class="bi bi-facebook me-1 text-primary"></i>Facebook URL</label>
              <input type="url" name="facebook_url" class="form-control"
                     value="<?= htmlspecialchars($s['facebook_url'], ENT_QUOTES) ?>"
                     placeholder="https://facebook.com/yourpage">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold"><i class="bi bi-twitter-x me-1"></i>Twitter / X URL</label>
              <input type="url" name="twitter_url" class="form-control"
                     value="<?= htmlspecialchars($s['twitter_url'], ENT_QUOTES) ?>"
                     placeholder="https://x.com/yourhandle">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold"><i class="bi bi-instagram me-1 text-danger"></i>Instagram URL</label>
              <input type="url" name="instagram_url" class="form-control"
                     value="<?= htmlspecialchars($s['instagram_url'], ENT_QUOTES) ?>"
                     placeholder="https://instagram.com/yourhandle">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold"><i class="bi bi-linkedin me-1 text-primary"></i>LinkedIn URL</label>
              <input type="url" name="linkedin_url" class="form-control"
                     value="<?= htmlspecialchars($s['linkedin_url'], ENT_QUOTES) ?>"
                     placeholder="https://linkedin.com/company/yourpage">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold"><i class="bi bi-whatsapp me-1 text-success"></i>WhatsApp Number</label>
              <input type="text" name="whatsapp_number" class="form-control"
                     value="<?= htmlspecialchars($s['whatsapp_number'], ENT_QUOTES) ?>"
                     placeholder="+234XXXXXXXXXX (international format)">
              <div class="form-text">Include country code, digits only after '+'. Leave blank to hide the widget.</div>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold"><i class="bi bi-whatsapp me-1 text-success"></i>WhatsApp Group Invite Link</label>
              <input type="url" name="whatsapp_group_link" class="form-control"
                     value="<?= htmlspecialchars($s['whatsapp_group_link'], ENT_QUOTES) ?>"
                     placeholder="https://chat.whatsapp.com/XXXXXXXXXXXXXXXXXXXX">
              <div class="form-text">Shown only to active members on their dashboard. Leave blank to hide.</div>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save Social Settings
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Payment Tab ───────────────────────────────────── -->
  <div class="tab-pane fade" id="payment">
    <div class="card">
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="payment">
          <div class="row g-3">
            <div class="col-12">
              <h6 class="settings-section-title">Registration Fee &amp; Membership Dues</h6>
              <div class="text-muted small mb-2">
                New members pay the one-time registration fee to join. Afterward, they pay recurring
                dues on whichever period they choose — Quarterly/Biannual/Annually are automatic multiples
                of the monthly rate.
              </div>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Registration Fee (₦, one-time)</label>
              <input type="number" name="registration_fee" class="form-control"
                     value="<?= htmlspecialchars($s['registration_fee'], ENT_QUOTES) ?>"
                     min="0" step="100" required>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Monthly Dues Rate (₦)</label>
              <input type="number" name="dues_monthly" id="duesMonthlyInput" class="form-control"
                     value="<?= htmlspecialchars($s['dues_monthly'], ENT_QUOTES) ?>"
                     min="0" step="50" required>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Computed Dues Periods</label>
              <div class="form-control-plaintext small" id="duesPreview">
                Quarterly: <strong><?= formatCurrency((float)$s['dues_monthly'] * 3) ?></strong> ·
                Biannual: <strong><?= formatCurrency((float)$s['dues_monthly'] * 6) ?></strong> ·
                Annually: <strong><?= formatCurrency((float)$s['dues_monthly'] * 12) ?></strong>
              </div>
            </div>

            <div class="col-12 mt-3">
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <h6 class="settings-section-title mb-1">Paystack Configuration</h6>
                    <div class="text-muted small">
                      When enabled and a public key is set, members can pay online by card, bank transfer, or USSD via Paystack.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="enable_paystack_payment" id="enable_paystack_payment"
                           value="1"
                           <?= $s['enable_paystack_payment'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Public Key</label>
              <input type="text" name="paystack_public_key" class="form-control font-monospace"
                     value="<?= htmlspecialchars($s['paystack_public_key'], ENT_QUOTES) ?>"
                     placeholder="pk_live_xxxx or pk_test_xxxx">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Secret Key</label>
              <div class="input-group">
                <input type="password" name="paystack_secret_key" id="psk" class="form-control font-monospace"
                       value="<?= htmlspecialchars($s['paystack_secret_key'], ENT_QUOTES) ?>"
                       placeholder="sk_live_xxxx or sk_test_xxxx">
                <button type="button" class="btn btn-outline-secondary" onclick="toggleField('psk','psk-eye')">
                  <i class="bi bi-eye" id="psk-eye"></i>
                </button>
              </div>
            </div>

            <div class="col-12 mt-3">
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <h6 class="settings-section-title mb-1">Bank Transfer Details (Offline Payments)</h6>
                    <div class="text-muted small">
                      When enabled, members can upload a bank transfer receipt for manual verification.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="enable_offline_payment" id="enable_offline_payment"
                           value="1"
                           <?= $s['enable_offline_payment'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Bank Name</label>
              <input type="text" name="bank_name" class="form-control"
                     value="<?= htmlspecialchars($s['bank_name'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Account Number</label>
              <input type="text" name="account_number" class="form-control font-monospace"
                     value="<?= htmlspecialchars($s['account_number'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Account Name</label>
              <input type="text" name="account_name" class="form-control"
                     value="<?= htmlspecialchars($s['account_name'], ENT_QUOTES) ?>">
            </div>

            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save Payment Settings
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── SMTP Tab ──────────────────────────────────────── -->
  <div class="tab-pane fade" id="smtp">
    <div class="card">
      <div class="card-body">
        <div class="alert alert-info small">
          <i class="bi bi-info-circle me-1"></i>
          These settings configure outbound email via PHPMailer. For Gmail, use App Passwords.
          <a href="https://support.google.com/accounts/answer/185833" target="_blank" rel="noopener" class="alert-link">Learn more</a>
        </div>
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="smtp">
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">SMTP Host</label>
              <input type="text" name="smtp_host" class="form-control"
                     value="<?= htmlspecialchars($s['smtp_host'], ENT_QUOTES) ?>"
                     placeholder="smtp.gmail.com">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label fw-semibold">Port</label>
              <input type="number" name="smtp_port" class="form-control"
                     value="<?= htmlspecialchars($s['smtp_port'], ENT_QUOTES) ?>"
                     placeholder="587">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label fw-semibold">Encryption</label>
              <select name="smtp_encryption" class="form-select">
                <option value="tls" <?= $s['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>TLS (STARTTLS)</option>
                <option value="ssl" <?= $s['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL</option>
              </select>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">SMTP Username</label>
              <input type="text" name="smtp_username" class="form-control"
                     value="<?= htmlspecialchars($s['smtp_username'], ENT_QUOTES) ?>"
                     placeholder="your@gmail.com">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">SMTP Password</label>
              <div class="input-group">
                <input type="password" name="smtp_password" id="smtp-pwd" class="form-control"
                       placeholder="Leave blank to keep current">
                <button type="button" class="btn btn-outline-secondary" onclick="toggleField('smtp-pwd','smtp-eye')">
                  <i class="bi bi-eye" id="smtp-eye"></i>
                </button>
              </div>
              <div class="form-text">Leave blank to keep the existing password.</div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">From Email</label>
              <input type="email" name="smtp_from_email" class="form-control"
                     value="<?= htmlspecialchars($s['smtp_from_email'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">From Name</label>
              <input type="text" name="smtp_from_name" class="form-control"
                     value="<?= htmlspecialchars($s['smtp_from_name'], ENT_QUOTES) ?>">
            </div>
            <div class="col-12">
              <hr class="my-2">
              <label class="form-label fw-semibold">Cron Key <span class="text-muted fw-normal small">(for scheduled reminders)</span></label>
              <div class="input-group">
                <input type="text" name="cron_key" class="form-control font-monospace"
                       value="<?= htmlspecialchars($s['cron_key'] ?? '', ENT_QUOTES) ?>"
                       placeholder="Leave blank to keep existing">
                <button type="button" class="btn btn-outline-secondary" id="genCronKey">Generate</button>
              </div>
              <div class="form-text">
                Used to secure the cron endpoint:
                <code><?= BASE_URL ?>/cron/expiry_reminders.php?key=YOUR_KEY</code>.
                Schedule this URL daily in cPanel Cron Jobs.
              </div>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save SMTP Settings
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Documents Tab ───────────────────────────────── -->
  <div class="tab-pane fade" id="documents">
    <div class="card">
      <div class="card-body">
        <h6 class="fw-semibold mb-3"><i class="bi bi-file-earmark-pdf-fill text-danger me-2"></i>Alumni Constitution</h6>
        <p class="text-muted small mb-3">
          Upload the Alumni Constitution PDF. Once uploaded, all members will see a
          <strong>View Constitution</strong> button on their dashboard.
        </p>

        <?php if ($s['constitution_pdf']): ?>
          <div class="alert alert-success d-flex align-items-center gap-3 mb-3">
            <i class="bi bi-file-earmark-check-fill fs-4"></i>
            <div class="flex-grow-1">
              <strong>Constitution is currently uploaded.</strong>
              <div class="small text-muted">File: <?= htmlspecialchars($s['constitution_pdf'], ENT_QUOTES) ?></div>
            </div>
            <a href="<?= BASE_URL ?>/assets/uploads/constitution/<?= urlencode($s['constitution_pdf']) ?>"
               target="_blank" class="btn btn-sm btn-outline-success" download>
              <i class="bi bi-download me-1"></i>Preview
            </a>
          </div>
        <?php else: ?>
          <div class="alert alert-warning small mb-3">
            <i class="bi bi-exclamation-triangle me-1"></i>
            No constitution has been uploaded yet. Members will not see the download button until one is uploaded.
          </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="documents">
          <div class="mb-3">
            <label class="form-label fw-semibold">
              <?= $s['constitution_pdf'] ? 'Replace Constitution PDF' : 'Upload Constitution PDF' ?>
              <span class="text-danger">*</span>
            </label>
            <input type="file" name="constitution_pdf" class="form-control" required
                   accept="application/pdf,.pdf">
            <div class="form-text">PDF only. Max 10 MB. <?= $s['constitution_pdf'] ? 'Uploading a new file will replace the existing one.' : '' ?></div>
          </div>
          <button type="submit" class="btn btn-danger">
            <i class="bi bi-upload me-1"></i><?= $s['constitution_pdf'] ? 'Replace Constitution' : 'Upload Constitution' ?>
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Welcome Popup Tab ────────────────────────────── -->
  <div class="tab-pane fade" id="popup">
    <div class="card">
      <div class="card-body">
        <h6 class="fw-semibold mb-3"><i class="bi bi-window-stack text-warning me-2"></i>Homepage Welcome Popup</h6>
        <p class="text-muted small mb-3">
          Shown once to first-time visitors on the homepage, before they register. Logged-in members
          never see it. If you edit the title or message, it will show again to visitors who already
          dismissed the old version.
        </p>
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="popup">
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="welcome_popup_enabled"
                   name="welcome_popup_enabled" value="1" <?= $s['welcome_popup_enabled'] ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="welcome_popup_enabled">Enable welcome popup</label>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Popup Title</label>
            <input type="text" name="welcome_popup_title" class="form-control"
                   value="<?= htmlspecialchars($s['welcome_popup_title'], ENT_QUOTES) ?>"
                   placeholder="e.g. Welcome to TUNEDIK Alumni!">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Popup Message</label>
            <textarea name="welcome_popup_content" class="form-control" rows="8"
                      placeholder="Information you want visitors to read before they register..."><?= htmlspecialchars($s['welcome_popup_content'], ENT_QUOTES) ?></textarea>
            <div class="form-text">Plain text, line breaks are preserved.</div>
          </div>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i>Save Popup Settings
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- ── ID Card Tab ─────────────────────────────────── -->
  <div class="tab-pane fade" id="idcard">
    <div class="card">
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="idcard">
          <div class="row g-3">

            <div class="col-12">
              <h6 class="fw-semibold"><i class="bi bi-card-text me-2"></i>Back of ID Card Content</h6>
              <p class="text-muted small mb-2">
                This text appears on the back of every member's ID card. Use it for association rules,
                emergency contact, disclaimer, or any other important information.
              </p>
              <textarea name="id_card_back_content" class="form-control" rows="8"
                        placeholder="e.g. This card is the property of TUNEDIK Alumni Association..."><?= htmlspecialchars($s['id_card_back_content'] ?? '', ENT_QUOTES) ?></textarea>
            </div>

            <div class="col-12 col-md-6">
              <h6 class="fw-semibold"><i class="bi bi-pen me-2"></i>President's Signature</h6>
              <p class="text-muted small mb-2">
                Upload a PNG/JPG image of the president's signature. It will appear at the bottom of the ID card back.
              </p>
              <input type="file" name="president_signature" class="form-control"
                     accept="image/png,image/jpeg,image/gif">
              <div class="form-text">PNG with transparent background recommended. Max 2 MB.</div>
              <?php if (!empty($s['president_signature'])): ?>
                <div class="mt-2 p-2 border rounded bg-light d-inline-block">
                  <img src="<?= BASE_URL ?>/assets/uploads/signatures/<?= htmlspecialchars($s['president_signature'], ENT_QUOTES) ?>"
                       alt="President Signature" style="max-height:60px">
                </div>
                <div class="form-text text-muted mt-1">Current signature (upload a new one to replace).</div>
              <?php endif; ?>
            </div>

            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save ID Card Settings
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Member Access Tab ──────────────────────────────── -->
  <div class="tab-pane fade" id="member_access">
    <div class="card">
      <div class="card-body">
        <p class="text-muted small mb-4">
          Control whether registered members who have not yet paid their membership fee
          are allowed to apply for election positions or be assigned to committees.
        </p>
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="member_access">
          <div class="row g-4">

            <div class="col-12">
              <h6 class="settings-section-title">Election Applications</h6>
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <div class="fw-semibold">Allow unpaid members to apply for positions</div>
                    <div class="text-muted small mt-1">
                      When enabled, any registered member (even without an active paid membership)
                      can submit a candidacy application for an open election position.
                      When disabled, only members with an active paid membership can apply.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="allow_unpaid_election_apply" id="allow_unpaid_election_apply"
                           value="1"
                           <?= $s['allow_unpaid_election_apply'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <div class="fw-semibold">Allow unpaid members to vote</div>
                    <div class="text-muted small mt-1">
                      When enabled, any registered member (even without an active paid membership)
                      can cast votes during an open election. When disabled, only members with an
                      active paid membership can vote.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="allow_unpaid_vote" id="allow_unpaid_vote"
                           value="1"
                           <?= $s['allow_unpaid_vote'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <h6 class="settings-section-title">Committee Assignment</h6>
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <div class="fw-semibold">Allow admin to assign unpaid members to committees</div>
                    <div class="text-muted small mt-1">
                      When enabled, the "Add Member" dropdown in committee management will include
                      all registered members regardless of payment status — unpaid members are
                      labelled <em>(Unpaid)</em> for clarity.
                      When disabled, only members with an active paid membership are listed.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="allow_unpaid_committee_assign" id="allow_unpaid_committee_assign"
                           value="1"
                           <?= $s['allow_unpaid_committee_assign'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <h6 class="settings-section-title">Member Nominations</h6>
              <div class="card bg-light border-0">
                <div class="card-body py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                  <div>
                    <div class="fw-semibold">Allow members to nominate others for election positions</div>
                    <div class="text-muted small mt-1">
                      When enabled, logged-in members can nominate any fellow member to stand for an
                      open election position. All members can view a <strong>Nomination Results</strong>
                      page that ranks nominees by the number of nominations received.
                      Nominations do not bypass the formal application process.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="allow_member_nominations" id="allow_member_nominations"
                           value="1"
                           <?= $s['allow_member_nominations'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>

            <!-- Email Verification -->
            <div class="col-12">
              <div class="card border-0 bg-light">
                <div class="card-body d-flex justify-content-between align-items-center gap-3 flex-wrap">
                  <div>
                    <div class="fw-semibold">Require Email Verification on Registration</div>
                    <div class="text-muted small">
                      New members must click a verification link before they can log in.
                      Requires SMTP to be configured. Disable if email is not set up yet.
                    </div>
                  </div>
                  <div class="form-check form-switch flex-shrink-0" style="min-width:60px">
                    <input class="form-check-input" type="checkbox" role="switch"
                           name="require_email_verification" id="require_email_verification"
                           value="1"
                           <?= $s['require_email_verification'] === '1' ? 'checked' : '' ?>
                           style="width:3em;height:1.5em;cursor:pointer">
                  </div>
                </div>
              </div>
            </div>

            <!-- Anti-Spam / CAPTCHA -->
            <div class="col-12">
              <h6 class="settings-section-title">Anti-Spam Protection (Registration)</h6>
              <div class="card bg-light border-0">
                <div class="card-body">
                  <div class="text-muted small mb-3">
                    A hidden honeypot field on the registration form is always active and blocks
                    basic bots automatically — no setup needed. For stronger protection, add a
                    Google reCAPTCHA v2 ("I'm not a robot") key pair below; leave both blank to
                    disable it. Get free keys at
                    <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener">google.com/recaptcha/admin</a>.
                  </div>
                  <div class="row g-3">
                    <div class="col-12 col-md-6">
                      <label class="form-label fw-semibold">reCAPTCHA Site Key</label>
                      <input type="text" name="recaptcha_site_key" class="form-control font-monospace"
                             value="<?= htmlspecialchars($s['recaptcha_site_key'], ENT_QUOTES) ?>"
                             placeholder="6Lc...">
                    </div>
                    <div class="col-12 col-md-6">
                      <label class="form-label fw-semibold">reCAPTCHA Secret Key</label>
                      <div class="input-group">
                        <input type="password" name="recaptcha_secret_key" id="rck" class="form-control font-monospace"
                               value="<?= htmlspecialchars($s['recaptcha_secret_key'], ENT_QUOTES) ?>"
                               placeholder="6Lc...">
                        <button type="button" class="btn btn-outline-secondary" onclick="toggleField('rck','rck-eye')">
                          <i class="bi bi-eye" id="rck-eye"></i>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>Save Member Access Settings
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ── Danger Zone Tab ───────────────────────────────── -->
  <div class="tab-pane fade" id="danger">
    <div class="card border-danger">
      <div class="card-header bg-danger text-white">
        <h6 class="fw-bold mb-0"><i class="bi bi-exclamation-triangle-fill me-2"></i>Reset Users & Payments</h6>
      </div>
      <div class="card-body">
        <div class="alert alert-danger">
          <strong>This permanently deletes every user account except admins</strong> — including their
          memberships, payments, election records, loans, forum posts, committee assignments, and
          notifications — and separately deletes <strong>all payment records</strong>, even any not tied
          to a deleted account. <strong>This cannot be undone.</strong> There is no backup taken by this
          action — make sure you have exported/backed up anything you need first.
        </div>
        <form method="POST" id="dangerResetForm">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="danger_reset">
          <div class="mb-3">
            <label class="form-label fw-semibold">
              Type <code>RESET ALL DATA</code> to confirm
            </label>
            <input type="text" name="confirm_phrase" id="dangerConfirmInput" class="form-control"
                   autocomplete="off" placeholder="RESET ALL DATA">
          </div>
          <button type="submit" id="dangerResetBtn" class="btn btn-danger fw-semibold" disabled>
            <i class="bi bi-trash3-fill me-1"></i>Permanently Reset Users & Payments
          </button>
        </form>
      </div>
    </div>
  </div>

</div><!-- /tab-content -->

<script>
function toggleField(inputId, iconId) {
  const input = document.getElementById(inputId);
  const icon  = document.getElementById(iconId);
  input.type  = input.type === 'password' ? 'text' : 'password';
  icon.className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}

// Live-update the computed dues period preview as the admin edits the monthly rate
(function () {
  const monthlyInput = document.getElementById('duesMonthlyInput');
  const preview       = document.getElementById('duesPreview');
  if (!monthlyInput || !preview) return;

  function formatNaira(n) {
    return '₦' + Number(n).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  monthlyInput.addEventListener('input', function () {
    const monthly = parseFloat(monthlyInput.value) || 0;
    preview.innerHTML = 'Quarterly: <strong>' + formatNaira(monthly * 3) + '</strong> &middot; '
      + 'Biannual: <strong>' + formatNaira(monthly * 6) + '</strong> &middot; '
      + 'Annually: <strong>' + formatNaira(monthly * 12) + '</strong>';
  });
})();

// Add loading state to all submit buttons in settings forms
(function () {
  const forms = document.querySelectorAll('.tab-pane form');
  
  forms.forEach(form => {
    form.addEventListener('submit', function (e) {
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        const originalHTML = submitBtn.innerHTML;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Saving...';
      }
      
      // Restore button if form validation fails (optional timeout safety)
      setTimeout(() => {
        if (submitBtn && document.activeElement === document.body) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalHTML;
        }
      }, 5000);
    });
  });
})();

// Restore active tab after redirect (runs after Bootstrap JS is loaded)
document.addEventListener('DOMContentLoaded', function () {
  const hash = location.hash;
  if (hash) {
    const tab = document.querySelector('[href="' + hash + '"]');
    if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
  }
});

// Enhance flash notification visibility
(function () {
  const observer = new MutationObserver(function(mutations) {
    mutations.forEach(function(mutation) {
      if (mutation.addedNodes.length) {
        mutation.addedNodes.forEach(function(node) {
          if (node.id && node.id.startsWith('flash-')) {
            // Make the flash notification more prominent by scrolling to top
            window.scrollTo({ top: 0, behavior: 'smooth' });
            // Optional: add a subtle pulse effect
            node.style.animation = 'pulse 0.6s ease-in-out';
          }
        });
      }
    });
  });
  
  observer.observe(document.body, { childList: true });
})();
</script>

<script>
var dangerInput = document.getElementById('dangerConfirmInput');
var dangerBtn   = document.getElementById('dangerResetBtn');
if (dangerInput && dangerBtn) {
    dangerInput.addEventListener('input', function() {
        dangerBtn.disabled = this.value !== 'RESET ALL DATA';
    });
    document.getElementById('dangerResetForm').addEventListener('submit', function(e) {
        if (!confirm('This will permanently delete ALL non-admin users and ALL payment records. This cannot be undone. Continue?')) {
            e.preventDefault();
        }
    });
}

var cronBtn = document.getElementById('genCronKey');
if (cronBtn) {
    cronBtn.addEventListener('click', function() {
        var chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        var key = '';
        for (var i = 0; i < 32; i++) key += chars[Math.floor(Math.random() * chars.length)];
        this.previousElementSibling.value = key;
    });
}
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
