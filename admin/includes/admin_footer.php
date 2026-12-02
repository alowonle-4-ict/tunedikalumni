    <!-- ── Admin Footer Bar ──────────────────────────────── -->
    <footer class="mt-5 py-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2 px-2"
            style="background:var(--gray-100);font-size:.78rem;color:#888">
      <span>&copy; <?= date('Y') ?> <?= htmlspecialchars($siteName ?? 'TUNEDIK Alumni', ENT_QUOTES) ?>. All rights reserved.</span>
      <span class="d-flex gap-3">
        <a href="<?= BASE_URL ?>/pages/dashboard.php" class="text-muted text-decoration-none">
          <i class="bi bi-person-circle me-1"></i>Member View
        </a>
        <a href="<?= BASE_URL ?>/pages/logout.php" class="text-muted text-decoration-none">
          <i class="bi bi-box-arrow-right me-1"></i>Logout
        </a>
      </span>
    </footer>

  </div><!-- /admin-main -->
</div><!-- /admin-wrapper -->

<?php
$waNum = getSetting('whatsapp_number');
if ($waNum): ?>
<a href="https://wa.me/<?= preg_replace('/\D/', '', $waNum) ?>?text=Hello%2C%20admin%20assistance%20needed."
   class="wa-float" target="_blank" rel="noopener" title="Chat on WhatsApp">
  <i class="bi bi-whatsapp"></i>
  <span class="wa-tooltip">Chat on WhatsApp</span>
</a>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
<?php if (ob_get_level() > 0) ob_end_flush(); ?>
