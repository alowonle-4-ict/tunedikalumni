<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once ROOT_PATH . '/includes/mailer.php';
require_once ROOT_PATH . '/includes/recaptcha.php';

if (isLoggedIn()) {
    redirect(BASE_URL . '/pages/dashboard.php');
}

$errors  = [];
$success = '';
$old     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    // Honeypot: real users never see or fill this field. Bots that auto-fill every
    // field do. Silently pretend success so the bot has no signal to adapt to.
    if (trim($_POST['website'] ?? '') !== '') {
        auditLog('bot_registration_blocked', 'Honeypot field filled from IP ' . $ip);
        setFlash('success', 'Registration successful! Please log in to continue.');
        redirect(BASE_URL . '/pages/login.php');
    }

    // Rate limit: max 5 registrations per 15 min per IP
    if (isRateLimited('reg_' . $ip)) {
        $errors[] = 'Too many registration attempts from your connection. Please wait 15 minutes and try again.';
    }

    if (recaptchaEnabled()) {
        $captchaResult = recaptchaVerify($_POST['g-recaptcha-response'] ?? '', $ip);
        if (!$captchaResult['ok']) {
            $errors[] = $captchaResult['error'];
        }
    }

    $rawCountry = trim($_POST['country'] ?? 'Nigeria');
    $old = [
        'first_name'      => trim($_POST['first_name']      ?? ''),
        'last_name'       => trim($_POST['last_name']       ?? ''),
        'email'           => trim($_POST['email']           ?? ''),
        'phone'           => trim($_POST['phone']           ?? ''),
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

    // Validation
    if (empty($old['first_name']))  $errors[] = 'First name is required.';
    if (empty($old['last_name']))   $errors[] = 'Last name is required.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email address is required.';
    if (empty($old['phone']))       $errors[] = 'Phone number is required.';
    if (strlen($password) < 8)     $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $password2)  $errors[] = 'Passwords do not match.';
    // State is required only for Nigeria; optional for all other countries
    if ($old['country'] === 'Nigeria' && empty($old['state'])) {
        $errors[] = 'Please select your state.';
    }
    if (empty($_POST['terms_accepted'])) {
        $errors[] = 'You must accept the Terms & Conditions to register.';
    }

    if (empty($errors)) {
        recordLoginAttempt('reg_' . $ip);
        $result = registerUser(array_merge($old, ['password' => $password, 'terms_accepted' => 1]));

        if ($result['ok']) {
            $user = getUserById($result['user_id']);
            if (!empty($result['verification_token'])) {
                sendVerificationEmail($user, $result['verification_token']);
                setFlash('info', 'Registration successful! Please check your email and click the verification link to activate your account.');
                redirect(BASE_URL . '/pages/login.php');
            } else {
                sendWelcomeEmail($user);
                setFlash('success', 'Registration successful! Please log in to continue.');
                redirect(BASE_URL . '/pages/login.php');
            }
        } else {
            $errors[] = $result['error'];
        }
    }
}

$years              = graduationYears();
$allCountriesStates = worldCountriesAndStates();
$countriesList      = countriesList();
$pageTitle = 'Register';
require_once ROOT_PATH . '/includes/header.php';
?>

<div class="auth-wrapper py-5" style="background:var(--gray-100);min-height:auto">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-7">

        <div class="card p-4 p-md-5 shadow">
          <div class="text-center mb-4">
            <i class="bi bi-mortarboard-fill" style="font-size:2.5rem;color:var(--primary)"></i>
            <h3 class="fw-bold mt-2">Create Account</h3>
            <p class="text-muted small">Register to join <?= htmlspecialchars(getSetting('site_name'), ENT_QUOTES) ?></p>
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

            <!-- Honeypot — hidden from real users, bots that auto-fill every field trip it -->
            <div style="position:absolute;left:-9999px;top:-9999px" aria-hidden="true">
              <label for="website">Leave this field blank</label>
              <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="row g-3">
              <div class="col-sm-6">
                <label class="form-label">First Name <span class="text-danger">*</span></label>
                <input type="text" name="first_name" class="form-control"
                       value="<?= htmlspecialchars($old['first_name'] ?? '', ENT_QUOTES) ?>" required>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Last Name <span class="text-danger">*</span></label>
                <input type="text" name="last_name" class="form-control"
                       value="<?= htmlspecialchars($old['last_name'] ?? '', ENT_QUOTES) ?>" required>
              </div>

              <div class="col-sm-6">
                <label class="form-label">Email Address <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control"
                       value="<?= htmlspecialchars($old['email'] ?? '', ENT_QUOTES) ?>" required>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                <input type="tel" name="phone" class="form-control"
                       value="<?= htmlspecialchars($old['phone'] ?? '', ENT_QUOTES) ?>" required>
              </div>

              <div class="col-sm-6">
                <label class="form-label">Country <span class="text-danger">*</span></label>
                <?php
                  $regCountrySelect = $old['country_select'] ?? ($old['country'] ?? 'Nigeria');
                  $regCustomText    = $old['country_custom'] ?? '';
                  $regShowCustom    = $regCountrySelect === 'Other';
                ?>
                <select name="country" id="country" class="form-select" required>
                  <?php foreach ($countriesList as $c): ?>
                    <option value="<?= htmlspecialchars($c, ENT_QUOTES) ?>"
                      <?= $regCountrySelect === $c ? 'selected' : '' ?>>
                      <?= htmlspecialchars($c === 'Other' ? 'Other (not listed)' : $c, ENT_QUOTES) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <input type="text" name="country_custom" id="country-custom-input"
                       class="form-control mt-2"
                       placeholder="Type your country name"
                       value="<?= htmlspecialchars($regCustomText, ENT_QUOTES) ?>"
                       style="<?= $regShowCustom ? '' : 'display:none' ?>">
                <div id="country-custom-hint" class="form-text" style="<?= $regShowCustom ? '' : 'display:none' ?>">
                  First 3 letters will be used in your membership ID (e.g. "France" → FRA).
                </div>
              </div>

              <div class="col-sm-6" id="state-group">
                <label class="form-label">State / Province / Region <span class="text-danger" id="state-required-star">*</span></label>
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
                <label class="form-label">Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password" id="pwd" class="form-control"
                         minlength="8" required placeholder="Min. 8 characters">
                  <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('pwd','eye1')">
                    <i class="bi bi-eye" id="eye1"></i>
                  </button>
                </div>
              </div>
              <div class="col-sm-6">
                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" name="password_confirm" id="pwd2" class="form-control"
                         required placeholder="Repeat password">
                  <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('pwd2','eye2')">
                    <i class="bi bi-eye" id="eye2"></i>
                  </button>
                </div>
              </div>

              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="terms_accepted"
                         id="terms" required value="1">
                  <label class="form-check-label small" for="terms">
                    I agree to the
                    <a href="<?= BASE_URL ?>/pages/terms.php" target="_blank" class="fw-semibold">Terms & Conditions</a>
                    and
                    <a href="<?= BASE_URL ?>/pages/terms.php#privacy" target="_blank" class="fw-semibold">Privacy Policy</a>.
                    <span class="text-danger">*</span>
                  </label>
                </div>
              </div>

              <?php if (recaptchaEnabled()): ?>
                <div class="col-12">
                  <div class="g-recaptcha" data-sitekey="<?= htmlspecialchars(getSetting('recaptcha_site_key'), ENT_QUOTES) ?>"></div>
                </div>
              <?php endif; ?>

              <div class="col-12">
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                  <i class="bi bi-person-check me-2"></i>Create Account
                </button>
              </div>
            </div>
          </form>

          <p class="text-center text-muted small mt-3 mb-0">
            Already have an account?
            <a href="<?= BASE_URL ?>/pages/login.php" class="fw-semibold">Log in</a>
          </p>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
// ── Dynamic Country → State ─────────────────────────────────────
var _allStates  = <?= json_encode($allCountriesStates, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var _savedState = <?= json_encode($old['state'] ?? '', JSON_HEX_TAG) ?>;

function populateStates(country, preselect) {
  var selectEl   = document.getElementById('state-select');
  var textEl     = document.getElementById('state-text');
  var stateGroup = document.getElementById('state-group');
  var starEl     = document.getElementById('state-required-star');
  if (!selectEl || !textEl || !stateGroup) return;

  var isNigeria = (country === 'Nigeria');
  if (starEl) starEl.style.display = isNigeria ? '' : 'none';

  // "Other" country → always free-text for state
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
    if (isNigeria) { selectEl.setAttribute('required', 'required'); }
    else           { selectEl.removeAttribute('required'); }
    textEl.style.display = 'none';
    textEl.disabled = true;
    textEl.removeAttribute('required');
  } else {
    selectEl.style.display = 'none';
    selectEl.disabled = true;
    selectEl.removeAttribute('required');
    textEl.style.display = '';
    textEl.disabled = false;
    if (isNigeria) { textEl.setAttribute('required', 'required'); }
    else           { textEl.removeAttribute('required'); }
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

<?php if (recaptchaEnabled()): ?>
  <script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
