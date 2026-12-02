<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$userId = (int)$user['id'];
$isDemo = !empty($user['is_demo']);
$errors = [];

// Auto-add columns if migrations haven't been run yet
try { getDB()->query('SELECT signature_file FROM users LIMIT 0'); }
catch (\PDOException $e) { getDB()->exec('ALTER TABLE users ADD COLUMN signature_file VARCHAR(255) DEFAULT NULL'); }

try { getDB()->query('SELECT date_of_birth FROM users LIMIT 0'); }
catch (\PDOException $e) { getDB()->exec('ALTER TABLE users ADD COLUMN date_of_birth DATE DEFAULT NULL'); }

try { getDB()->query('SELECT nok_name FROM users LIMIT 0'); }
catch (\PDOException $e) {
    getDB()->exec('ALTER TABLE users
        ADD COLUMN nok_name         VARCHAR(150) DEFAULT NULL,
        ADD COLUMN nok_relationship VARCHAR(80)  DEFAULT NULL,
        ADD COLUMN nok_phone        VARCHAR(30)  DEFAULT NULL,
        ADD COLUMN nok_email        VARCHAR(150) DEFAULT NULL,
        ADD COLUMN nok_address      TEXT         DEFAULT NULL');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = $_POST['action'] ?? '';

    // ── Upload Avatar ────────────────────────────────────────
    if ($action === 'avatar') {
        $file = $_FILES['profile_picture'] ?? null;

        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Please select an image to upload.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload error. Please try again.';
        } else {
            $allowed   = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $maxBytes  = 2 * 1024 * 1024; // 2 MB
            $finfo     = new finfo(FILEINFO_MIME_TYPE);
            $mimeType  = $finfo->file($file['tmp_name']);

            if (!in_array($mimeType, $allowed, true)) {
                $errors[] = 'Only JPEG, PNG, GIF, and WebP images are allowed.';
            } elseif ($file['size'] > $maxBytes) {
                $errors[] = 'Image must be 2 MB or smaller.';
            } else {
                $ext      = match($mimeType) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/gif'  => 'gif',
                    'image/webp' => 'webp',
                };
                $filename = md5('avatar_' . $userId . '_' . time()) . '.' . $ext;
                $destDir  = ROOT_PATH . '/assets/uploads/avatars/';
                $destPath = $destDir . $filename;

                if (!is_dir($destDir)) {
                    mkdir($destDir, 0755, true);
                }

                if (move_uploaded_file($file['tmp_name'], $destPath)) {
                    $db = getDB();

                    // Delete old avatar file if it exists
                    $old = $db->prepare('SELECT profile_picture FROM users WHERE id=:id');
                    $old->execute([':id' => $userId]);
                    $oldPic = $old->fetchColumn();
                    if ($oldPic && file_exists($destDir . $oldPic)) {
                        @unlink($destDir . $oldPic);
                    }

                    $db->prepare('UPDATE users SET profile_picture=:pic WHERE id=:id')
                       ->execute([':pic' => $filename, ':id' => $userId]);

                    setFlash('success', 'Profile picture updated.');
                    redirect(BASE_URL . '/pages/profile.php');
                } else {
                    $errors[] = 'Failed to save the image. Please try again.';
                }
            }
        }
    }

    // ── Remove Avatar ────────────────────────────────────────
    if ($action === 'remove_avatar') {
        $db  = getDB();
        $old = $db->prepare('SELECT profile_picture FROM users WHERE id=:id');
        $old->execute([':id' => $userId]);
        $oldPic = $old->fetchColumn();
        if ($oldPic) {
            $path = ROOT_PATH . '/assets/uploads/avatars/' . $oldPic;
            if (file_exists($path)) @unlink($path);
        }
        $db->prepare('UPDATE users SET profile_picture=NULL WHERE id=:id')
           ->execute([':id' => $userId]);
        setFlash('success', 'Profile picture removed.');
        redirect(BASE_URL . '/pages/profile.php');
    }

    // ── Update Profile ───────────────────────────────────────
    if ($action === 'profile') {
        $rawCountry = trim($_POST['country'] ?? 'Nigeria');
        $resolvedCountry = $rawCountry === 'Other'
            ? (trim($_POST['country_custom'] ?? '') ?: 'Other')
            : $rawCountry;

        $data = [
            'first_name'       => $isDemo ? $user['first_name'] : trim($_POST['first_name'] ?? ''),
            'last_name'        => $isDemo ? $user['last_name']  : trim($_POST['last_name']  ?? ''),
            'phone'            => trim($_POST['phone']            ?? ''),
            'state'            => trim($_POST['state']            ?? ''),
            'country'          => $resolvedCountry,
            'department'       => trim($_POST['department']       ?? ''),
            'graduation_year'  => trim($_POST['graduation_year']  ?? ''),
            'matric_number'    => trim($_POST['matric_number']    ?? ''),
            'current_job_role' => trim($_POST['current_job_role'] ?? ''),
            'date_of_birth'    => trim($_POST['date_of_birth']    ?? ''),
        ];

        if (empty($data['first_name'])) $errors[] = 'First name is required.';
        if (empty($data['last_name']))  $errors[] = 'Last name is required.';

        if (empty($errors)) {
            $db = getDB();
            $db->prepare(
                'UPDATE users SET first_name=:fn, last_name=:ln, phone=:ph,
                  state=:st, country=:co, department=:dp, graduation_year=:gy,
                  matric_number=:mn, current_job_role=:jr, date_of_birth=:dob
                 WHERE id=:id'
            )->execute([
                ':fn'  => $data['first_name'],
                ':ln'  => $data['last_name'],
                ':ph'  => $data['phone'],
                ':st'  => $data['state'],
                ':co'  => $data['country'],
                ':dp'  => $data['department'],
                ':gy'  => $data['graduation_year'] ?: null,
                ':mn'  => $data['matric_number']   ?: null,
                ':jr'  => $data['current_job_role'] ?: null,
                ':dob' => $data['date_of_birth']   ?: null,
                ':id'  => $userId,
            ]);

            regenerateMembershipIdIfPlaceholder($userId, $data['state'], $data['country']);

            $_SESSION['user_name'] = $data['first_name'];
            setFlash('success', 'Profile updated successfully.');
            redirect(BASE_URL . '/pages/profile.php');
        }
    }

    // ── Upload Signature ────────────────────────────────────
    if ($action === 'upload_signature') {
        $file = $_FILES['signature_image'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Please select an image of your signature.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload error. Please try again.';
        } else {
            $allowed  = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $maxBytes = 2 * 1024 * 1024;
            $finfo    = new finfo(FILEINFO_MIME_TYPE);
            $mime     = $finfo->file($file['tmp_name']);
            if (!in_array($mime, $allowed, true)) {
                $errors[] = 'Only JPEG, PNG, GIF, or WebP allowed.';
            } elseif ($file['size'] > $maxBytes) {
                $errors[] = 'Signature image must be 2 MB or smaller.';
            } else {
                $ext     = match($mime) { 'image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp', default=>'jpg' };
                $fname   = 'sig_' . md5($userId . '_' . time()) . '.' . $ext;
                $destDir = ROOT_PATH . '/assets/uploads/member_signatures/';
                if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                if (move_uploaded_file($file['tmp_name'], $destDir . $fname)) {
                    $db      = getDB();
                    $oldStmt = $db->prepare('SELECT signature_file FROM users WHERE id=:id');
                    $oldStmt->execute([':id' => $userId]);
                    $oldF = $oldStmt->fetchColumn();
                    if ($oldF && file_exists($destDir . $oldF)) @unlink($destDir . $oldF);
                    $db->prepare('UPDATE users SET signature_file=:sf WHERE id=:id')
                       ->execute([':sf' => $fname, ':id' => $userId]);
                    setFlash('success', 'Signature saved.');
                    redirect(BASE_URL . '/pages/profile.php#signature');
                } else {
                    $errors[] = 'Failed to save signature. Please try again.';
                }
            }
        }
    }

    // ── Remove Signature ────────────────────────────────────
    if ($action === 'remove_signature') {
        $db   = getDB();
        $oldF = $db->prepare('SELECT signature_file FROM users WHERE id=:id');
        $oldF->execute([':id' => $userId]);
        $sig  = $oldF->fetchColumn();
        if ($sig) {
            $path = ROOT_PATH . '/assets/uploads/member_signatures/' . $sig;
            if (file_exists($path)) @unlink($path);
        }
        $db->prepare('UPDATE users SET signature_file=NULL WHERE id=:id')->execute([':id' => $userId]);
        setFlash('success', 'Signature removed.');
        redirect(BASE_URL . '/pages/profile.php#signature');
    }

    // ── Next of Kin ──────────────────────────────────────────
    if ($action === 'next_of_kin') {
        $nok = [
            'nok_name'         => trim($_POST['nok_name']         ?? ''),
            'nok_relationship' => trim($_POST['nok_relationship'] ?? ''),
            'nok_phone'        => trim($_POST['nok_phone']        ?? ''),
            'nok_email'        => trim($_POST['nok_email']        ?? ''),
            'nok_address'      => trim($_POST['nok_address']      ?? ''),
        ];

        if (!empty($nok['nok_email']) && !filter_var($nok['nok_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address for your next of kin.';
        }

        if (empty($errors)) {
            getDB()->prepare(
                'UPDATE users SET nok_name=:nn, nok_relationship=:nr, nok_phone=:np,
                  nok_email=:ne, nok_address=:na WHERE id=:id'
            )->execute([
                ':nn' => $nok['nok_name']         ?: null,
                ':nr' => $nok['nok_relationship'] ?: null,
                ':np' => $nok['nok_phone']        ?: null,
                ':ne' => $nok['nok_email']        ?: null,
                ':na' => $nok['nok_address']      ?: null,
                ':id' => $userId,
            ]);
            setFlash('success', 'Next of kin details saved.');
            redirect(BASE_URL . '/pages/profile.php#next-of-kin');
        }
    }

    // ── Change Password ──────────────────────────────────────
    if ($action === 'password' && $isDemo) {
        $errors[] = 'Password changes are disabled for the demo account.';
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password'])) {
            $errors[] = 'Current password is incorrect.';
        }
        if (strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }
        if ($new !== $confirm) {
            $errors[] = 'New passwords do not match.';
        }

        if (empty($errors)) {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
            getDB()->prepare('UPDATE users SET password=:pw, password_changed_at=NOW() WHERE id=:id')
                   ->execute([':pw' => $hash, ':id' => $userId]);
            // Regenerate session so the new password_changed_at is reflected immediately
            session_regenerate_id(true);
            $_SESSION['logged_in_at'] = time();
            setFlash('success', 'Password changed successfully.');
            redirect(BASE_URL . '/pages/profile.php');
        }
    }
}

// Re-fetch after any update
$user               = getUserById($userId);
$years              = graduationYears();
$allCountriesStates = worldCountriesAndStates();
$countriesList      = countriesList();

// Determine whether the saved country is a custom (not-in-list) value
$savedCountry           = $user['country'] ?? 'Nigeria';
$isCustomCountry        = $savedCountry !== '' && !in_array($savedCountry, $countriesList, true);
$countryDropdownValue   = $isCustomCountry ? 'Other' : $savedCountry;
$customCountryText      = $isCustomCountry ? $savedCountry : '';

require_once ROOT_PATH . '/includes/committee_functions.php';
$myCommittees = getUserCommittees($userId);

$avatarUrl = userAvatarUrl($user);

$pageTitle = 'My Profile';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="container py-4" style="max-width:760px">
  <div class="mb-4">
    <a href="<?= BASE_URL ?>/pages/dashboard.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
  </div>

  <?= renderFlash() ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <ul class="mb-0 ps-3">
        <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e, ENT_QUOTES) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <!-- ── Avatar + Name header ──────────────────────────────── -->
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex align-items-center gap-4 flex-wrap">

        <!-- Avatar display -->
        <div class="position-relative flex-shrink-0">
          <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
               alt="Profile picture"
               id="avatarPreview"
               style="width:100px;height:100px;object-fit:cover;border-radius:50%;border:3px solid var(--bs-primary)">
        </div>

        <!-- Name + meta -->
        <div class="flex-grow-1">
          <h4 class="fw-bold mb-0">
            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES) ?>
          </h4>
          <div class="text-muted small mt-1"><?= htmlspecialchars($user['email'], ENT_QUOTES) ?></div>
          <?php if ($user['matric_number']): ?>
            <div class="small mt-1">
              <span class="badge bg-secondary">
                <i class="bi bi-hash me-1"></i><?= htmlspecialchars($user['matric_number'], ENT_QUOTES) ?>
              </span>
            </div>
          <?php endif; ?>
        </div>

        <!-- Upload / remove buttons -->
        <div class="d-flex flex-column gap-2 flex-shrink-0">
          <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#avatarModal">
            <i class="bi bi-camera-fill me-1"></i>Change Photo
          </button>
          <?php if ($user['profile_picture']): ?>
            <form method="post" onsubmit="return confirm('Remove your profile picture?')">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="remove_avatar">
              <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                <i class="bi bi-trash me-1"></i>Remove
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- ── Personal Information ───────────────────────────────── -->
  <div class="card mb-4">
    <div class="card-header bg-white py-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-pencil-square me-2"></i>Personal Information</h6>
    </div>
    <div class="card-body">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="profile">
        <div class="row g-3">
          <div class="col-12 col-sm-6">
            <label class="form-label">First Name <span class="text-danger">*</span></label>
            <input type="text" name="first_name" class="form-control<?= $isDemo ? ' bg-light' : '' ?>"
                   value="<?= htmlspecialchars($user['first_name'], ENT_QUOTES) ?>" required
                   <?= $isDemo ? 'readonly' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Last Name <span class="text-danger">*</span></label>
            <input type="text" name="last_name" class="form-control<?= $isDemo ? ' bg-light' : '' ?>"
                   value="<?= htmlspecialchars($user['last_name'], ENT_QUOTES) ?>" required
                   <?= $isDemo ? 'readonly' : '' ?>>
            <?php if ($isDemo): ?>
              <div class="form-text">Name is locked for the shared demo account.</div>
            <?php endif; ?>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Email</label>
            <input type="email" class="form-control bg-light"
                   value="<?= htmlspecialchars($user['email'], ENT_QUOTES) ?>" disabled>
            <div class="form-text">Email cannot be changed.</div>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Phone</label>
            <input type="tel" name="phone" class="form-control"
                   value="<?= htmlspecialchars($user['phone'] ?? '', ENT_QUOTES) ?>">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Matric Number</label>
            <input type="text" name="matric_number" class="form-control"
                   value="<?= htmlspecialchars($user['matric_number'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. UNI/2015/001">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Department / Faculty</label>
            <input type="text" name="department" class="form-control"
                   value="<?= htmlspecialchars($user['department'] ?? '', ENT_QUOTES) ?>">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Graduation Year</label>
            <select name="graduation_year" class="form-select">
              <option value="">— Select Year —</option>
              <?php foreach ($years as $y): ?>
                <option value="<?= $y ?>" <?= ($user['graduation_year'] ?? '') == $y ? 'selected' : '' ?>><?= $y ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Country</label>
            <select name="country" id="country" class="form-select">
              <?php foreach ($countriesList as $c): ?>
                <option value="<?= htmlspecialchars($c, ENT_QUOTES) ?>"
                  <?= $countryDropdownValue === $c ? 'selected' : '' ?>>
                  <?= htmlspecialchars($c === 'Other' ? 'Other (not listed)' : $c, ENT_QUOTES) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <input type="text" name="country_custom" id="country-custom-input"
                   class="form-control mt-2"
                   placeholder="Type your country name"
                   value="<?= htmlspecialchars($customCountryText, ENT_QUOTES) ?>"
                   style="<?= $isCustomCountry ? '' : 'display:none' ?>">
            <div id="country-custom-hint" class="form-text" style="<?= $isCustomCountry ? '' : 'display:none' ?>">
              First 3 letters will be used in your membership ID (e.g. "France" → FRA).
            </div>
          </div>
          <div class="col-12 col-sm-6" id="state-group">
            <label class="form-label">State / Province / Region</label>
            <select name="state" id="state-select" class="form-select">
              <option value="">— Select —</option>
            </select>
            <input type="text" name="state" id="state-text" class="form-control"
                   placeholder="Enter your state / province / region"
                   value="<?= htmlspecialchars($user['state'] ?? '', ENT_QUOTES) ?>"
                   style="display:none" disabled>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label"><i class="bi bi-briefcase me-1"></i>Current Job Role / Occupation</label>
            <input type="text" name="current_job_role" class="form-control"
                   value="<?= htmlspecialchars($user['current_job_role'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. Software Engineer, Civil Servant, Doctor">
            <div class="form-text">This appears on your ID card and in the member directory.</div>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label"><i class="bi bi-cake2 me-1"></i>Date of Birth</label>
            <input type="date" name="date_of_birth" class="form-control"
                   value="<?= htmlspecialchars($user['date_of_birth'] ?? '', ENT_QUOTES) ?>"
                   max="<?= date('Y-m-d', strtotime('-10 years')) ?>">
            <div class="form-text">Used to celebrate your birthday on the home page.</div>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check-lg me-1"></i>Save Changes
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Next of Kin ──────────────────────────────────────────── -->
  <div class="card mb-4" id="next-of-kin">
    <div class="card-header bg-white py-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-people me-2"></i>Next of Kin</h6>
    </div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        This information is kept confidential and will only be used in emergency situations.
      </p>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="next_of_kin">
        <div class="row g-3">
          <div class="col-12 col-sm-6">
            <label class="form-label">Full Name</label>
            <input type="text" name="nok_name" class="form-control"
                   value="<?= htmlspecialchars($user['nok_name'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. Jane Doe">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Relationship</label>
            <select name="nok_relationship" class="form-select">
              <option value="">— Select —</option>
              <?php foreach (['Spouse','Parent','Child','Sibling','Guardian','Relative','Friend','Other'] as $rel): ?>
                <option value="<?= $rel ?>"
                  <?= ($user['nok_relationship'] ?? '') === $rel ? 'selected' : '' ?>>
                  <?= $rel ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Phone Number</label>
            <input type="tel" name="nok_phone" class="form-control"
                   value="<?= htmlspecialchars($user['nok_phone'] ?? '', ENT_QUOTES) ?>"
                   placeholder="e.g. 08012345678">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Email Address</label>
            <input type="email" name="nok_email" class="form-control"
                   value="<?= htmlspecialchars($user['nok_email'] ?? '', ENT_QUOTES) ?>"
                   placeholder="Optional">
          </div>
          <div class="col-12">
            <label class="form-label">Address</label>
            <textarea name="nok_address" class="form-control" rows="2"
                      placeholder="Optional — residential address"><?= htmlspecialchars($user['nok_address'] ?? '', ENT_QUOTES) ?></textarea>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check-lg me-1"></i>Save Next of Kin
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Change Password ────────────────────────────────────── -->
  <div class="card mb-4">
    <div class="card-header bg-white py-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-key me-2"></i>Change Password</h6>
    </div>
    <div class="card-body">
      <?php if ($isDemo): ?>
        <div class="alert alert-secondary small mb-0">
          <i class="bi bi-lock-fill me-1"></i>Password changes are disabled for the shared demo account.
        </div>
      <?php else: ?>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="password">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">New Password</label>
            <input type="password" name="new_password" class="form-control" minlength="8" required>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control" required>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-outline-danger">
              <i class="bi bi-shield-lock me-1"></i>Change Password
            </button>
          </div>
        </div>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── Member Signature ─────────────────────────────────── -->
  <div class="card mb-4" id="signature">
    <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
      <h6 class="fw-bold mb-0"><i class="bi bi-pen-fill me-2 text-primary"></i>My Signature</h6>
      <?php if (!empty($user['signature_file'])): ?>
        <form method="post" class="d-inline" onsubmit="return confirm('Remove your signature?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="remove_signature">
          <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Remove</button>
        </form>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        Upload an image of your handwritten signature. It will appear on your membership ID card.
        <br>For best results, sign on white paper, take a clear photo, and crop tightly around the signature.
        <strong>PNG with white background</strong> works best.
      </p>

      <?php if (!empty($user['signature_file'])): ?>
        <div class="mb-3 p-3 border rounded bg-light d-inline-block">
          <img src="<?= BASE_URL ?>/assets/uploads/member_signatures/<?= htmlspecialchars($user['signature_file'], ENT_QUOTES) ?>"
               alt="My Signature"
               style="max-height:70px;max-width:260px;object-fit:contain;display:block">
          <div class="text-muted mt-2" style="font-size:.72rem"><i class="bi bi-check-circle-fill text-success me-1"></i>Signature on file</div>
        </div>
      <?php else: ?>
        <div class="alert alert-info small py-2">
          <i class="bi bi-info-circle me-1"></i>No signature uploaded yet — a blank line will appear on your ID card.
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" class="mt-3">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="upload_signature">
        <div class="d-flex gap-3 align-items-end flex-wrap">
          <div>
            <label class="form-label fw-semibold small">
              <?= !empty($user['signature_file']) ? 'Replace Signature Image' : 'Upload Signature Image' ?>
            </label>
            <input type="file" name="signature_image" id="sigInput" class="form-control form-control-sm"
                   accept="image/png,image/jpeg,image/gif,image/webp" required>
            <div class="form-text">PNG/JPG/GIF/WebP · max 2 MB</div>
          </div>
          <div class="mb-3">
            <button type="submit" class="btn btn-primary btn-sm">
              <i class="bi bi-upload me-1"></i><?= !empty($user['signature_file']) ? 'Replace' : 'Upload' ?>
            </button>
          </div>
        </div>
        <!-- Live preview -->
        <img id="sigPreview" src="" alt="" style="display:none;max-height:60px;border:1px dashed #ccc;border-radius:4px;padding:4px;background:#fff;margin-top:6px">
      </form>
    </div>
  </div>

  <!-- ── Committee Participation ───────────────────────────── -->
  <?php if (!empty($myCommittees)): ?>
  <div class="card mt-0">
    <div class="card-header bg-white py-3">
      <h6 class="fw-bold mb-0"><i class="bi bi-people-fill me-2 text-primary"></i>Committee Participation</h6>
    </div>
    <div class="card-body p-0">
      <div class="list-group list-group-flush">
        <?php foreach ($myCommittees as $c):
          $cmeta    = committeeStatusMeta($c['status']);
          $durEnd   = ($c['status'] !== 'active' && $c['end_date']) ? $c['end_date'] : null;
          $duration = committeeDuration($c['start_date'], $durEnd);
        ?>
        <a href="<?= BASE_URL ?>/pages/committee_detail.php?id=<?= $c['id'] ?>"
           class="list-group-item list-group-item-action py-3 text-decoration-none <?= $c['status'] === 'dissolved' ? 'text-muted' : '' ?>">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <div>
              <div class="fw-semibold small">
                <?php if ($c['committee_role'] === 'chair'): ?>
                  <i class="bi bi-person-badge-fill text-warning me-1"></i>
                <?php else: ?>
                  <i class="bi bi-person me-1 text-muted"></i>
                <?php endif; ?>
                <?= htmlspecialchars($c['name'], ENT_QUOTES) ?>
              </div>
              <div class="text-muted mt-1" style="font-size:.75rem">
                <?= date('d M Y', strtotime($c['start_date'])) ?>
                <?= $c['end_date'] ? ' — ' . date('d M Y', strtotime($c['end_date'])) : ' — Present' ?>
                &middot; <?= $duration ?>
              </div>
            </div>
            <div class="text-end flex-shrink-0">
              <span class="badge bg-<?= $c['committee_role'] === 'chair' ? 'warning text-dark' : 'secondary' ?> d-block mb-1">
                <?= $c['committee_role'] === 'chair' ? 'Chair' : 'Member' ?>
              </span>
              <span class="badge bg-<?= $cmeta['badge'] ?>">
                <i class="bi <?= $cmeta['icon'] ?> me-1"></i><?= $cmeta['label'] ?>
              </span>
            </div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- ── Avatar Upload Modal ────────────────────────────────────── -->
<div class="modal fade" id="avatarModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="avatar">
        <div class="modal-header">
          <h6 class="modal-title fw-bold"><i class="bi bi-camera-fill me-2"></i>Upload Profile Photo</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body text-center">
          <!-- Live preview -->
          <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
               id="modalPreview"
               style="width:100px;height:100px;object-fit:cover;border-radius:50%;border:3px solid var(--bs-primary);margin-bottom:1rem">

          <div class="mb-3">
            <label class="form-label small fw-semibold">Choose image</label>
            <input type="file" name="profile_picture" id="picInput"
                   class="form-control form-control-sm"
                   accept="image/jpeg,image/png,image/gif,image/webp">
            <div class="form-text">JPEG, PNG, GIF or WebP — max 2 MB</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-upload me-1"></i>Upload
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// ── Dynamic Country → State ─────────────────────────────────────
var _allStates  = <?= json_encode($allCountriesStates, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var _savedState = <?= json_encode($isCustomCountry ? '' : ($user['state'] ?? ''), JSON_HEX_TAG) ?>;

function populateStates(country, preselect) {
  var selectEl   = document.getElementById('state-select');
  var textEl     = document.getElementById('state-text');
  var stateGroup = document.getElementById('state-group');
  if (!selectEl || !textEl || !stateGroup) return;

  // "Other" country → free-text state (no dropdown)
  var map   = (country === 'Other') ? {} : (_allStates[country] || {});
  var names = Object.keys(map);

  if (names.length > 0) {
    selectEl.innerHTML = '<option value="">— Select State / Province —</option>';
    names.forEach(function(s) {
      var opt = document.createElement('option');
      opt.value = s;
      opt.textContent = s;
      if (s === preselect) opt.selected = true;
      selectEl.appendChild(opt);
    });
    selectEl.style.display = '';
    selectEl.disabled = false;
    textEl.style.display = 'none';
    textEl.disabled = true;
  } else {
    selectEl.style.display = 'none';
    selectEl.disabled = true;
    textEl.style.display = '';
    textEl.disabled = false;
    if (preselect) textEl.value = preselect;
  }
}

function toggleCustomCountry(country) {
  var customInput = document.getElementById('country-custom-input');
  var customHint  = document.getElementById('country-custom-hint');
  if (!customInput) return;
  var show = (country === 'Other');
  customInput.style.display = show ? '' : 'none';
  customInput.disabled      = !show;
  if (customHint) customHint.style.display = show ? '' : 'none';
  if (!show) customInput.value = '';
}

document.addEventListener('DOMContentLoaded', function() {
  var countryEl = document.getElementById('country');
  if (!countryEl) return;
  toggleCustomCountry(countryEl.value);
  populateStates(countryEl.value, _savedState);
  countryEl.addEventListener('change', function() {
    toggleCustomCountry(this.value);
    populateStates(this.value, '');
  });
});

// Avatar live preview in the modal
document.getElementById('picInput').addEventListener('change', function() {
  var file = this.files[0];
  if (!file) return;
  var reader = new FileReader();
  reader.onload = function(e) {
    document.getElementById('modalPreview').src  = e.target.result;
    document.getElementById('avatarPreview').src = e.target.result;
  };
  reader.readAsDataURL(file);
});

// Signature live preview
var sigInput = document.getElementById('sigInput');
if (sigInput) {
  sigInput.addEventListener('change', function() {
    var file = this.files[0];
    if (!file) return;
    var reader = new FileReader();
    reader.onload = function(e) {
      var prev = document.getElementById('sigPreview');
      prev.src = e.target.result;
      prev.style.display = 'block';
    };
    reader.readAsDataURL(file);
  });
}
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
