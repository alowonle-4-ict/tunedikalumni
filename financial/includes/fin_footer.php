  </div><!-- /admin-main -->
</div><!-- /admin-wrapper -->

<?php
$waNum = getSetting('whatsapp_number');
if ($waNum): ?>
<a href="https://wa.me/<?= preg_replace('/\D/', '', $waNum) ?>" class="wa-float" target="_blank" rel="noopener">
  <i class="bi bi-whatsapp"></i>
  <span class="wa-tooltip">Chat on WhatsApp</span>
</a>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
<?php if (ob_get_level() > 0) ob_end_flush(); ?>
