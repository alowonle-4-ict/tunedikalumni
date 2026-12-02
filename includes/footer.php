<?php
/**
 * TUNEDIK — Public Footer + WhatsApp Widget
 */
if (!defined('BASE_URL')) {
    require_once dirname(__DIR__) . '/config/app.php';
}

$siteName    = getSetting('site_name', 'TUNEDIK Alumni');
$waNum       = getSetting('whatsapp_number');
$fbUrl       = getSetting('facebook_url');
$twUrl       = getSetting('twitter_url');
$igUrl       = getSetting('instagram_url');
$liUrl       = getSetting('linkedin_url');
$email       = getSetting('site_email');
$phone       = getSetting('site_phone');
$address     = getSetting('site_address');
$devUrl      = getSetting('developer_url');
?>
</main><!-- /main -->

<!-- ── Footer ──────────────────────────────────────────────── -->
<footer class="footer-custom mt-auto">
  <div class="container pb-4">
    <div class="row g-5">

      <!-- Brand col -->
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 mb-3">
          <i class="bi bi-mortarboard-fill fs-4" style="color:var(--accent)"></i>
          <span style="color:var(--footer-heading);font-size:1.1rem;font-weight:800;letter-spacing:.01em">
            <?= htmlspecialchars($siteName, ENT_QUOTES) ?>
          </span>
        </div>
        <p>Connecting alumni across Nigeria and beyond. Stay engaged, renew your membership, and grow your professional network.</p>

        <!-- Social icons -->
        <?php if ($fbUrl || $twUrl || $igUrl || $liUrl): ?>
        <div class="social-icons mt-3">
          <?php if ($fbUrl): ?>
            <a href="<?= htmlspecialchars($fbUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener" title="Facebook">
              <i class="bi bi-facebook"></i>
            </a>
          <?php endif; ?>
          <?php if ($twUrl): ?>
            <a href="<?= htmlspecialchars($twUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener" title="Twitter / X">
              <i class="bi bi-twitter-x"></i>
            </a>
          <?php endif; ?>
          <?php if ($igUrl): ?>
            <a href="<?= htmlspecialchars($igUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener" title="Instagram">
              <i class="bi bi-instagram"></i>
            </a>
          <?php endif; ?>
          <?php if ($liUrl): ?>
            <a href="<?= htmlspecialchars($liUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener" title="LinkedIn">
              <i class="bi bi-linkedin"></i>
            </a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Quick links col -->
      <div class="col-sm-6 col-lg-4">
        <h6>Quick Links</h6>
        <ul class="list-unstyled mb-0">
          <li><a href="<?= BASE_URL ?>/">Home</a></li>
          <li><a href="<?= BASE_URL ?>/pages/register.php">Register</a></li>
          <li><a href="<?= BASE_URL ?>/pages/login.php">Member Login</a></li>
          <li><a href="<?= BASE_URL ?>/pages/dashboard.php">My Dashboard</a></li>
          <li><a href="<?= BASE_URL ?>/pages/payment.php">Pay Membership</a></li>
        </ul>
      </div>

      <!-- Contact col -->
      <div class="col-sm-6 col-lg-4">
        <h6>Contact Us</h6>
        <ul class="list-unstyled mb-0">
          <?php if ($email): ?>
            <li>
              <i class="bi bi-envelope-fill"></i>
              <span><?= htmlspecialchars($email, ENT_QUOTES) ?></span>
            </li>
          <?php endif; ?>
          <?php if ($phone): ?>
            <li>
              <i class="bi bi-telephone-fill"></i>
              <span><?= htmlspecialchars($phone, ENT_QUOTES) ?></span>
            </li>
          <?php endif; ?>
          <?php if ($address): ?>
            <li>
              <i class="bi bi-geo-alt-fill"></i>
              <span><?= htmlspecialchars($address, ENT_QUOTES) ?></span>
            </li>
          <?php endif; ?>
          <?php if ($waNum): ?>
            <li>
              <i class="bi bi-whatsapp" style="color:#25D366"></i>
              <span><?= htmlspecialchars($waNum, ENT_QUOTES) ?></span>
            </li>
          <?php endif; ?>
        </ul>
      </div>

    </div><!-- /row -->
  </div>

  <!-- Bottom bar -->
  <hr>
  <div class="footer-bottom">
    <div class="container">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small>&copy; <?= date('Y') ?> <?= htmlspecialchars($siteName, ENT_QUOTES) ?>. All rights reserved.</small>
        <small>Developed by
          <?php if ($devUrl): ?>
            <a href="<?= htmlspecialchars($devUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener"
               style="color:var(--footer-link-hover);text-decoration:none">TUNEDIK IT TEAM</a>
          <?php else: ?>
            TUNEDIK IT TEAM
          <?php endif; ?>
        </small>
      </div>
    </div>
  </div>
</footer>

<?php if ($waNum): ?>
<!-- ── WhatsApp Floating Widget ─────────────────────────────── -->
<a href="https://wa.me/<?= preg_replace('/\D/', '', $waNum) ?>?text=Hello%2C%20I%20need%20assistance%20with%20my%20TUNEDIK%20Alumni%20membership."
   class="wa-float" target="_blank" rel="noopener" title="Chat on WhatsApp">
  <i class="bi bi-whatsapp"></i>
  <span class="wa-tooltip">Chat on WhatsApp</span>
</a>
<?php endif; ?>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom JS -->
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>

<?php if (isLoggedIn()): ?>
<script>
(function() {
  var badge    = document.getElementById('notifBadge');
  if (!badge) return;

  function pollNotifications() {
    fetch('<?= BASE_URL ?>/api/notification_count.php', { credentials: 'same-origin' })
      .then(function(r) { return r.ok ? r.json() : null; })
      .then(function(data) {
        if (!data) return;
        var n = data.count || 0;
        if (n > 0) {
          badge.textContent = n > 9 ? '9+' : n;
          badge.style.display = '';
        } else {
          badge.style.display = 'none';
        }
      })
      .catch(function() {});
  }

  // Poll every 60 seconds
  setInterval(pollNotifications, 60000);
}());
</script>
<?php endif; ?>
</body>
</html>
<?php if (ob_get_level() > 0) ob_end_flush(); ?>
