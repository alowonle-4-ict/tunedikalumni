<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$userId = (int)$user['id'];

// Already completed setup (e.g. stale bookmark) — nothing to do here
if (empty($user['must_change_password'])) {
    redirect(BASE_URL . '/pages/dashboard.php');
}

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $rawCountry = trim($_POST['country'] ?? 'Nigeria');
    $old = [
        'email'           => trim($_POST['email']           ?? ''),
        'country'         => $rawCountry === 'Other'
            ? (trim($_POST['country_custom'] ?? '') ?: 'Other')
            : $rawCountry,
        'country_select'  => $rawCountry,
        'country_custom'  => trim($_POST['country_custom']  ?? ''),
        'state'           => trim($_POST['state']           ?? ''),
        'department'      => trim($_POST['department']      ?? ''),
        'graduation_year' => trim($_POST['graduation_year'] ?? ''),
    ];

    $password  = $_POST['password']         ?? '';
    $password2 = $_POST['password_confirm'] ?? '';

    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    } else {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id FROM users WHERE email = :em AND id != :id LIMIT 1');
        $stmt->execute([':em' => $old['email'], ':id' => $userId]);
        if ($stmt->fetch()) {
            $errors[] = 'That email address is already in use by another account.';
        }
    }

    if (strlen($password) < 8) {
        $errors[] = 'New password must be at least 8 characters.';
    } elseif ($password === '12345678') {
        $errors[] = 'Please choose a new password — you cannot keep the default password.';
    }
    if ($password !== $password2) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        getDB()->prepare(
            'UPDATE users SET
               email = :em, password = :pw, password_changed_at = NOW(), must_change_password = 0,
               state = :st, country = :co, department = :dp, graduation_year = :gy
             WHERE id = :id'
        )->execute([
            ':em' => $old['email'],
            ':pw' => $hash,
            ':st' => $old['state'] ?: null,
            ':co' => $old['country'],
            ':dp' => $old['department'] ?: null,
            ':gy' => $old['graduation_year'] ?: null,
            ':id' => $userId,
        ]);

        regenerateMembershipIdIfPlaceholder($userId, $old['state'], $old['country']);

        session_regenerate_id(true);
        $_SESSION['logged_in_at'] = time();

        setFlash('success', 'Your account is set up. Welcome!');

        $role = $user['role'];
        if ($role === 'admin') {
            redirect(BASE_URL . '/admin/');
        } elseif ($role === 'financial_secretary') {
            redirect(BASE_URL . '/financial/');
        } else {
            redirect(BASE_URL . '/pages/dashboard.php');
        }
    }
}

$years              = graduationYears();
$allCountriesStates = worldCountriesAndStates();
$countriesList      = countriesList();
$pageTitle = 'Complete Your Account';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper py-5" style="background:var(--gray-100);min-height:auto">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-7">

        <div class="card p-4 p-md-5 shadow">
          <div class="text-center mb-4">
            <i class="bi bi-shield-lock-fill" style="font-size:2.5rem;color:var(--primary)"></i>
            <h3 class="fw-bold mt-2">Complete Your Account</h3>
            <p class="text-muted small">
              Welcome, <?= htmlspecialchars($user['first_name'], ENT_QUOTES) ?>! For security, set your own
              email address and password before continuing.
            </p>
          </div>

          <?php if ($errors): ?>
            <div class="alert alert-danger">
              <ul class="mb-0 ps-3">
                <?php foreach ($errors as $e): ?>
                  <li><?= htmlspecialchars($e, ENT_QUOTES) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrfField() ?>

            <div class="row g-3">
              <div class="col-sm-6">
                <label class="form-label">First Name</label>
                <input type="text" class="form-control bg-light"
                       value="<?= htmlspecialchars($user['first_name'], ENT_QUOTES) ?>" disabled>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Last Name</label>
                <input type="text" class="form-control bg-light"
                       value="<?= htmlspecialchars($user['last_name'], ENT_QUOTES) ?>" disabled>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Phone Number</label>
                <input type="text" class="form-control bg-light"
                       value="<?= htmlspecialchars($user['phone'] ?? '', ENT_QUOTES) ?>" disabled>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Email Address <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control"
                       value="<?= htmlspecialchars($old['email'] ?? '', ENT_QUOTES) ?>" required>
                <div class="form-text">This becomes your login username from now on.</div>
              </div>

              <div class="col-sm-6">
                <label class="form-label">Country</label>
                <?php
                  $curCountrySelect = $old['country_select'] ?? ($user['country'] ?: 'Nigeria');
                  $curCustomText    = $old['country_custom'] ?? '';
                  $curShowCustom    = $curCountrySelect === 'Other';
                ?>
                <select name="country" id="country" class="form-select">
                  <?php foreach ($countriesList as $c): ?>
                    <option value="<?= htmlspecialchars($c, ENT_QUOTES) ?>"
                      <?= $curCountrySelect === $c ? 'selected' : '' ?>>
                      <?= htmlspecialchars($c === 'Other' ? 'Other (not listed)' : $c, ENT_QUOTES) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <input type="text" name="country_custom" id="country-custom-input"
                       class="form-control mt-2"
                       placeholder="Type your country name"
                       value="<?= htmlspecialchars($curCustomText, ENT_QUOTES) ?>"
                       style="<?= $curShowCustom ? '' : 'display:none' ?>">
              </div>

              <div class="col-sm-6" id="state-group">
                <label class="form-label">State / Province / Region</label>
                <select name="state" id="state-select" class="form-select">
                  <option value="">— Select —</option>
                </select>
                <input type="text" name="state" id="state-text" class="form-control"
                       placeholder="Enter your state / province / region"
                       value="<?= htmlspecialchars($old['state'] ?? '', ENT_QUOTES) ?>"
                       style="display:none" disabled>
              </div>

              <div class="col-sm-6">
                <label class="form-label">Department / Faculty</label>
                <input type="text" name="department" class="form-control"
                       value="<?= htmlspecialchars($old['department'] ?? '', ENT_QUOTES) ?>">
              </div>
              <div class="col-sm-6">
                <label class="form-label">Graduation Year</label>
                <select name="graduation_year" class="form-select">
                  <option value="">— Select Year —</option>
                  <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= (($old['graduation_year'] ?? '') == $y) ? 'selected' : '' ?>><?= $y ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-sm-6">
                <label class="form-label">New Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password" id="pwd" class="form-control"
                         minlength="8" required placeholder="Min. 8 characters">
                  <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('pwd','eye1')">
                    <i class="bi bi-eye" id="eye1"></i>
                  </button>
                </div>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Confirm New Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password_confirm" id="pwd2" class="form-control"
                         required placeholder="Repeat password">
                  <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('pwd2','eye2')">
                    <i class="bi bi-eye" id="eye2"></i>
                  </button>
                </div>
              </div>

              <div class="col-12">
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                  <i class="bi bi-check-circle me-2"></i>Save & Continue
                </button>
              </div>
            </div>
          </form>

          <p class="text-center text-muted small mt-3 mb-0">
            <a href="<?= BASE_URL ?>/pages/logout.php" class="text-muted">Log out</a>
          </p>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
var _allStates  = <?= json_encode($allCountriesStates, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var _savedState = <?= json_encode($old['state'] ?? '', JSON_HEX_TAG) ?>;

function populateStates(country, preselect) {
  var selectEl   = document.getElementById('state-select');
  var textEl     = document.getElementById('state-text');
  var stateGroup = document.getElementById('state-group');
  if (!selectEl || !textEl || !stateGroup) return;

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
  if (!customInput) return;
  var show = (country === 'Other');
  customInput.style.display = show ? '' : 'none';
  customInput.disabled      = !show;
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

function togglePwd(inputId, iconId) {
  const input = document.getElementById(inputId);
  const icon  = document.getElementById(iconId);
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password';
    icon.className = 'bi bi-eye';
  }
}
</script>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
