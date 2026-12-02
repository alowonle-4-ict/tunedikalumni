<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user       = currentUser();
$userId     = (int)$user['id'];
$membership = getUserMembership($userId);

if (!$membership || $membership['status'] !== 'active') {
    setFlash('warning', 'You need an active membership to view your ID card.');
    redirect(BASE_URL . '/pages/dashboard.php');
}

$db       = getDB();
$siteName = getSetting('site_name', 'TUNEDIK Alumni');
$siteAddr = getSetting('site_address', '');
$logoFile = getSetting('logo');
$logoSrc  = $logoFile
    ? BASE_URL . '/assets/uploads/logo/' . htmlspecialchars($logoFile, ENT_QUOTES)
    : null;

$backContent      = getSetting('id_card_back_content', '');
$presidentSigFile = getSetting('president_signature', '');
$presidentSigSrc  = $presidentSigFile
    ? BASE_URL . '/assets/uploads/signatures/' . htmlspecialchars($presidentSigFile, ENT_QUOTES)
    : null;

$memberSigSrc = !empty($user['signature_file'])
    ? BASE_URL . '/assets/uploads/member_signatures/' . htmlspecialchars($user['signature_file'], ENT_QUOTES)
    : null;

$qrData = BASE_URL . '/pages/member_profile.php?mid=' . urlencode($membership['membership_id']);

// Show only first two words of site name on card (e.g. "TUNEDIK Alumni" not "TUNEDIK Alumni Management System")
$cardWords   = explode(' ', trim($siteName));
$cardOrgName = implode(' ', array_slice($cardWords, 0, 2));

// Exco position
$excoPosition = null;
try {
    $s = $db->prepare(
        "SELECT ep.title FROM election_applications ea
         JOIN election_positions ep ON ep.id = ea.position_id
         WHERE ea.user_id=:uid AND ea.status='approved' AND ep.voting_end<NOW()
           AND ea.id=(SELECT ev.application_id FROM election_votes ev
                      WHERE ev.position_id=ep.id
                      GROUP BY ev.application_id ORDER BY COUNT(*) DESC LIMIT 1)
         LIMIT 1"
    );
    $s->execute([':uid' => $userId]);
    $r = $s->fetch();
    if ($r) $excoPosition = $r['title'];
} catch (\Throwable $e) {}

// Split name for two-line display like the sample
$firstName = strtoupper($user['first_name']);
$lastName  = strtoupper($user['last_name']);

$pageTitle = 'My ID Card';
require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-5 bg-light">
<div class="container">

  <div class="text-center mb-5">
    <h4 class="fw-bold"><i class="bi bi-person-badge-fill me-2"></i>My Membership ID Card</h4>
    <p class="text-muted small mb-0">
      85.6 × 54 mm (ISO/IEC 7810) &nbsp;&middot;&nbsp;
      Print: <strong>Portrait · Scale 100% · Margins Default</strong>
    </p>
  </div>

  <div id="card-stage">

    <!-- ═══════════════ FRONT ═══════════════ -->
    <div class="card-wrap">
      <p class="card-label no-print">FRONT</p>
      <div class="id-card" id="card-front">

        <!-- ── Blue left panel ── -->
        <div class="ic-left">
          <!-- org identity at top of panel -->
          <div class="ic-left-head">
            <?php if ($logoSrc): ?>
              <div class="ic-ll-wrap"><img src="<?= $logoSrc ?>" alt="" class="ic-ll"></div>
            <?php else: ?>
              <i class="bi bi-mortarboard-fill ic-ll-icon"></i>
            <?php endif; ?>
            <div class="ic-left-org">
              <span class="ic-left-name"><?= htmlspecialchars(strtoupper($cardOrgName), ENT_QUOTES) ?></span>
            </div>
          </div>

          <!-- white circle cutout where photo sits — purely CSS decoration -->
          <div class="ic-cutout"></div>

          <!-- validity at bottom of panel -->
          <div class="ic-left-foot">
            <div class="ic-valid-val">
              <?= date('M Y', strtotime($membership['membership_start_date'])) ?>
              &ndash;
              <?= date('M Y', strtotime($membership['membership_expiry_date'])) ?>
            </div>
            <div class="ic-valid-lbl">Valid Period</div>
          </div>
        </div>

        <!-- ── Circular passport photo ── -->
        <div class="ic-photo-wrap">
          <img src="<?= htmlspecialchars(userAvatarUrl($user), ENT_QUOTES) ?>"
               alt="Photo" class="ic-photo">
        </div>

        <!-- ── White right content area ── -->
        <div class="ic-right">
          <div class="ic-card-badge">MEMBERSHIP CARD</div>

          <div class="ic-member-name">
            <?= $firstName ?><br><?= $lastName ?>
          </div>

          <?php if ($excoPosition): ?>
            <div class="ic-role ic-role-exco">&#9733; <?= htmlspecialchars($excoPosition, ENT_QUOTES) ?></div>
          <?php elseif (!empty($user['current_job_role'])): ?>
            <div class="ic-role"><?= htmlspecialchars($user['current_job_role'], ENT_QUOTES) ?></div>
          <?php endif; ?>

          <div class="ic-divider"></div>

          <!-- Info rows -->
          <div class="ic-rows">
            <div class="ic-row">
              <span class="ic-rl">ID Card</span>
              <span class="ic-rs">:</span>
              <span class="ic-rv ic-rv-id"><?= htmlspecialchars($membership['membership_id'], ENT_QUOTES) ?></span>
            </div>
            <?php if (!empty($user['email'])): ?>
            <div class="ic-row">
              <span class="ic-rl">Email</span>
              <span class="ic-rs">:</span>
              <span class="ic-rv"><?= htmlspecialchars($user['email'], ENT_QUOTES) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($user['department'])): ?>
            <div class="ic-row">
              <span class="ic-rl">Dept</span>
              <span class="ic-rs">:</span>
              <span class="ic-rv"><?= htmlspecialchars($user['department'], ENT_QUOTES) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($user['phone'])): ?>
            <div class="ic-row">
              <span class="ic-rl">Phone</span>
              <span class="ic-rs">:</span>
              <span class="ic-rv"><?= htmlspecialchars($user['phone'], ENT_QUOTES) ?></span>
            </div>
            <?php elseif (!empty($user['graduation_year'])): ?>
            <div class="ic-row">
              <span class="ic-rl">Class</span>
              <span class="ic-rs">:</span>
              <span class="ic-rv"><?= (int)$user['graduation_year'] ?></span>
            </div>
            <?php endif; ?>
          </div>

          <!-- Signature — centred, lifted slightly from bottom -->
          <div class="ic-sig-row">
            <div class="ic-sig-block">
              <?php if ($memberSigSrc): ?>
                <img src="<?= $memberSigSrc ?>" alt="Sig" class="ic-sig-img">
              <?php else: ?>
                <div class="ic-sig-blank"></div>
              <?php endif; ?>
              <span class="ic-sig-lbl">Member's Signature</span>
            </div>
          </div>
        </div><!-- /ic-right -->

      </div><!-- /card-front -->
    </div>

    <!-- ═══════════════ BACK ═══════════════ -->
    <div class="card-wrap">
      <p class="card-label no-print">BACK</p>
      <div class="id-card" id="card-back">

        <!-- ── Blue right panel (mirrored) ── -->
        <div class="ic-right-panel">
          <div class="ic-rp-head">
            <div class="ic-rp-year">ISSUED <?= date('Y') ?></div>
          </div>
          <!-- QR code centred in panel -->
          <div class="ic-rp-qr" id="back-qr"></div>
          <div class="ic-rp-foot">
            <span class="ic-rp-verify">Scan to Verify</span>
          </div>
        </div>

        <!-- ── White left content area ── -->
        <div class="ic-back-left">
          <!-- org identity — centred -->
          <div class="ic-bl-head">
            <?php if ($logoSrc): ?>
              <img src="<?= $logoSrc ?>" alt="" class="ic-bl-logo">
            <?php else: ?>
              <i class="bi bi-mortarboard-fill" style="font-size:20px;color:var(--ic-blue)"></i>
            <?php endif; ?>
            <div class="ic-bl-orgname"><?= htmlspecialchars(strtoupper($cardOrgName), ENT_QUOTES) ?></div>
          </div>

          <!-- back content text -->
          <div class="ic-bl-body">
            <?php if ($backContent): ?>
              <?= nl2br(htmlspecialchars($backContent, ENT_QUOTES)) ?>
            <?php else: ?>
              This card is the property of <?= htmlspecialchars($siteName, ENT_QUOTES) ?>.
              If found, please return to the association.
              Unauthorised use is prohibited.
            <?php endif; ?>
          </div>

          <!-- president signature — centred, lifted -->
          <div class="ic-bl-sig">
            <?php if ($presidentSigSrc): ?>
              <img src="<?= $presidentSigSrc ?>" alt="" class="ic-bl-sigimg">
            <?php else: ?>
              <div class="ic-bl-sigline"></div>
            <?php endif; ?>
            <span class="ic-bl-siglbl">President's Signature</span>
          </div>
        </div>

      </div><!-- /card-back -->
    </div>

  </div><!-- /#card-stage -->

  <!-- Actions -->
  <div class="d-flex gap-2 justify-content-center mt-5 flex-wrap px-2 no-print">
    <button class="btn btn-primary px-5" onclick="window.print()">
      <i class="bi bi-printer me-2"></i>Print / Save as PDF
    </button>
    <?php if (empty($user['signature_file'])): ?>
      <a href="<?= BASE_URL ?>/pages/profile.php#signature" class="btn btn-outline-success">
        <i class="bi bi-pen me-2"></i>Upload My Signature
      </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/pages/dashboard.php" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left me-2"></i>Dashboard
    </a>
  </div>

</div>
</section>

<!-- QRCode.js — onload ensures QRCode is defined before calling makeQR -->
<script>
function makeQR(id, text, size) {
  var el = document.getElementById(id);
  if (!el) return;
  el.innerHTML = '';
  new QRCode(el, {
    text: text, width: size, height: size,
    colorDark: '#000000', colorLight: '#ffffff',
    correctLevel: QRCode.CorrectLevel.M
  });
  // QRCode.js creates both canvas and img; keep canvas only
  var img = el.querySelector('img');
  if (img) img.style.display = 'none';
}
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"
        onload="makeQR('back-qr','<?= addslashes(htmlspecialchars($qrData, ENT_QUOTES)) ?>',60)"></script>

<script>
/* ── Responsive card scaling ──────────────────────────────────
   Uses transform-origin: top left so only right + bottom
   margins need adjusting — simple and exact.
   ────────────────────────────────────────────────────────────*/
function resizeCards() {
  var stage = document.getElementById('card-stage');
  if (!stage) return;

  var BASE_W = 323;
  var BASE_H = 204;
  var MAX_SC = 1.78;
  var pad    = 32; // total horizontal breathing room

  var avail = stage.clientWidth - pad;
  var sc    = Math.min(MAX_SC, avail / BASE_W);
  sc        = Math.max(0.55, sc);

  var addW = Math.round(BASE_W * (sc - 1)); // positive when sc>1, negative when sc<1
  var addH = Math.round(BASE_H * (sc - 1));

  document.querySelectorAll('.id-card').forEach(function(card) {
    card.style.transformOrigin = 'top left';
    card.style.transform       = 'scale(' + sc + ')';
    card.style.marginRight     = addW + 'px';
    card.style.marginBottom    = (addH + 20) + 'px'; // 20px gap between cards
  });

  stage.style.gap = '0'; // gap handled by marginBottom
}

document.addEventListener('DOMContentLoaded', resizeCards);
window.addEventListener('resize', resizeCards);
</script>

<style>
/* ═══════════════════════════════════════════════════
   TUNEDIK ID Card — ISO/IEC 7810 ID-1
   Physical:  85.6 × 54 mm  →  323 × 204 px @ 96dpi
   On screen: scale(1.78) → ~575 × 363 px visible
   ═══════════════════════════════════════════════════ */

/* -- Tokens ---------------------------------------- */
:root {
  --ic-blue:   #1a3a5c;   /* primary panel navy      */
  --ic-blue2:  #0d2237;   /* deeper accent           */
  --ic-white:  #ffffff;
  --ic-ink:    #0d1b2a;   /* name / dark text        */
  --ic-label:  #444444;
  --ic-value:  #222222;
  --ic-muted:  #888888;
  --ic-divider:#d4d8e2;
  --ic-gold:   #f5a623;
}

/* -- Stage — portrait: cards stacked vertically ---- */
#card-stage {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 36px;
  width: 100%;
}
.card-wrap  { display: flex; flex-direction: column; align-items: center; gap: 12px; width: 100%; }
.card-label { font-size: .7rem; font-weight: 700; letter-spacing: .12em; color: #999; }

/* ═══════════════════════════════════════════════════
   SHELL — white background, precise grid of rows
   Scale is applied by JS (resizeCards) so the card
   always fits the available viewport width.
   ═══════════════════════════════════════════════════ */
.id-card {
  width:  323px;
  height: 204px;

  /* JS sets transform + margins at runtime */
  transform-origin: top left;

  border-radius: 12px;
  overflow: hidden;
  position: relative;
  background: var(--ic-white);
  box-shadow: 0 14px 50px rgba(0,0,0,.30), 0 2px 8px rgba(0,0,0,.12);
  font-family: Arial, Helvetica, sans-serif;
}

/* ═══════════════════════════════════════════════════
   FRONT — BLUE LEFT PANEL
   ═══════════════════════════════════════════════════ */
.ic-left {
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 112px;
  background: linear-gradient(175deg, var(--ic-blue) 0%, var(--ic-blue2) 100%);
  border-radius: 12px 0 0 12px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 8px 6px;
  z-index: 1;
  overflow: visible;
}

/* White circle notch on the right edge — creates concave gap for photo */
.ic-cutout {
  position: absolute;
  right: -42px;          /* half of 84px diameter sticks into white area */
  top: 50%;
  transform: translateY(-50%);
  width: 84px;
  height: 84px;
  background: var(--ic-white);
  border-radius: 50%;
  z-index: 2;
}

.ic-left-head {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  position: relative;
  z-index: 3;
}
.ic-ll-wrap  { background: #fff; border-radius: 6px; padding: 3px 6px; display: flex; align-items: center; justify-content: center; }
.ic-ll       { height: 30px; object-fit: contain; display: block; }
.ic-ll-icon  { font-size: 22px; color: #fff; }
.ic-left-org { display: flex; flex-direction: column; align-items: center; }
.ic-left-name { font-size: 7px; font-weight: 800; color: rgba(255,255,255,.95); text-align: center; line-height: 1.3; margin-top: 2px; }
.ic-left-sub  { font-size: 5px; color: rgba(255,255,255,.55); text-align: center; }

.ic-left-foot {
  display: flex;
  flex-direction: column;
  align-items: center;
  position: relative;
  z-index: 3;
}
.ic-valid-val { font-size: 6px; font-weight: 700; color: rgba(255,255,255,.85); text-align: center; }
.ic-valid-lbl { font-size: 5px; color: rgba(255,255,255,.45); text-transform: uppercase; letter-spacing: .5px; }

/* ═══════════════════════════════════════════════════
   FRONT — CIRCULAR PHOTO
   Centre is at x=112px (right edge of panel), y=102px (card mid)
   Diameter 78px (radius 39px)  →  extends from x=73 to x=151
   ═══════════════════════════════════════════════════ */
.ic-photo-wrap {
  position: absolute;
  left: 112px;           /* center at panel right edge */
  top:  50%;
  transform: translate(-50%, -50%);
  width:  78px;
  height: 78px;
  border-radius: 50%;
  border: 3.5px solid var(--ic-white);
  box-shadow: 0 3px 12px rgba(0,0,0,.30);
  overflow: hidden;
  z-index: 4;
  background: #ccc;
}
.ic-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 5%;
  display: block;
}

/* ═══════════════════════════════════════════════════
   FRONT — WHITE RIGHT CONTENT AREA
   Starts at x=153px (photo right edge + 2px gap)
   ═══════════════════════════════════════════════════ */
.ic-right {
  position: absolute;
  left:  153px;
  right:   0;
  top:     0;
  bottom:  0;
  padding: 7px 7px 5px 4px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  overflow: hidden;
}

.ic-card-badge {
  font-size: 5px;
  font-weight: 700;
  letter-spacing: 1px;
  color: var(--ic-muted);
  text-transform: uppercase;
}

.ic-member-name {
  font-size: 12.5px;
  font-weight: 900;
  color: var(--ic-ink);
  line-height: 1.2;
  letter-spacing: .2px;
}

.ic-role {
  font-size: 8px;
  font-weight: 600;
  color: var(--ic-blue);
  margin-top: 1px;
}
.ic-role-exco { color: var(--ic-gold); }

.ic-divider {
  height: 1px;
  background: var(--ic-divider);
  margin: 3px 0 0; /* rows now self-centre via justify-content:center */
}

/* Info rows — flex:1 fills space, justify-content:center vertically centres the rows in it */
.ic-rows  { display: flex; flex-direction: column; gap: 3px; flex: 1; justify-content: center; }
.ic-row   { display: flex; align-items: baseline; gap: 3px; line-height: 1.4; }
.ic-rl    { font-size: 8px; font-weight: 700; color: var(--ic-label); min-width: 38px; }
.ic-rs    { font-size: 8px; color: var(--ic-muted); flex-shrink: 0; }
.ic-rv    { font-size: 8px; color: var(--ic-value); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ic-rv-id { font-family: 'Courier New', monospace; font-weight: 700; font-size: 8.5px; color: var(--ic-blue); }

/* Signature — centred, lifted from bottom edge */
.ic-sig-row {
  display: flex;
  align-items: center;
  justify-content: center;   /* centred horizontally */
  padding-top: 3px;
  margin-bottom: 6px;        /* lifts it up from the very bottom */
  border-top: 1px solid var(--ic-divider);
}
.ic-sig-block   { display: flex; flex-direction: column; align-items: center; gap: 2px; }
.ic-sig-img     { max-height: 18px; max-width: 70px; object-fit: contain; }
.ic-sig-blank   { width: 70px; border-bottom: 1px solid #bbb; height: 16px; }
.ic-sig-lbl     { font-size: 5px; color: var(--ic-muted); }

/* ═══════════════════════════════════════════════════
   BACK — MIRRORED: blue panel on RIGHT, text on LEFT
   ═══════════════════════════════════════════════════ */
#card-back {
  /* overrides */
}

/* Blue right panel */
.ic-right-panel {
  position: absolute;
  right: 0; top: 0; bottom: 0;
  width: 112px;
  background: linear-gradient(175deg, var(--ic-blue) 0%, var(--ic-blue2) 100%);
  border-radius: 0 12px 12px 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 8px 6px;
  z-index: 1;
}
.ic-rp-head   { display: flex; flex-direction: column; align-items: center; position: relative; z-index: 3; }
.ic-rp-year   { font-size: 5.5px; color: rgba(255,255,255,.55); letter-spacing: .5px; text-transform: uppercase; }
.ic-rp-qr     { position: relative; z-index: 5; background: #fff; border-radius: 4px; padding: 3px; }
#back-qr canvas {
  display: block;
  width:  60px !important;
  height: 60px !important;
  border-radius: 2px;
  background: #fff;
  padding: 2px;
}
.ic-rp-foot   { display: flex; flex-direction: column; align-items: center; position: relative; z-index: 3; }
.ic-rp-verify { font-size: 5px; color: rgba(255,255,255,.55); text-transform: uppercase; letter-spacing: .5px; }

/* White left content (back) */
.ic-back-left {
  position: absolute;
  left: 0; right: 112px; top: 0; bottom: 0;
  padding: 16px 8px 10px 10px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
}
.ic-bl-head {
  display: flex;
  flex-direction: column;   /* stack logo above name */
  align-items: center;      /* centred */
  gap: 3px;
  padding-bottom: 5px;
  border-bottom: 1px solid var(--ic-divider);
}
.ic-bl-logo    { height: 22px; object-fit: contain; } /* bigger logo */
.ic-bl-orgname { font-size: 7.5px; font-weight: 800; color: var(--ic-blue); text-align: center; letter-spacing: .3px; }

.ic-bl-body {
  flex: 1;
  font-size: 8px;
  color: #444;
  line-height: 1.6;
  overflow: hidden;
  padding: 4px 0 2px;
  text-align: center;
}

.ic-bl-sig  { display: flex; flex-direction: column; align-items: center; gap: 2px; margin-bottom: 8px; } /* centred + lifted */
.ic-bl-sigimg  { max-height: 20px; max-width: 90px; object-fit: contain; }
.ic-bl-sigline { width: 90px; border-bottom: 1px solid #bbb; height: 18px; }
.ic-bl-siglbl  { font-size: 5.5px; color: var(--ic-muted); }

/* ═══════════════════════════════════════════════════
   PRINT
   ═══════════════════════════════════════════════════ */
@media print {
  @page { size: A4 portrait; margin: 15mm 20mm; }

  nav, .no-print, footer,
  section > .container > :not(#card-stage) { display: none !important; }
  body      { background: #fff; margin: 0; }
  section   { padding: 0 !important; }
  .container { max-width: 100% !important; padding: 0 !important; }

  #card-stage {
    display: flex !important;
    flex-direction: column !important;
    align-items: center !important;
    gap: 10mm !important;
    padding: 0 !important;
  }
  .card-wrap  { gap: 0 !important; }
  .card-label { display: none !important; }

  .id-card {
    transform: none !important;
    margin-right:  0 !important;
    margin-bottom: 0 !important;
    width:  85.6mm !important;
    height: 54mm !important;
    border-radius: 3mm !important;
    box-shadow: none !important;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
}
</style>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
