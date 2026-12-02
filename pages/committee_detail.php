<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/committee_functions.php';

$id        = (int)($_GET['id'] ?? 0);
$committee = getCommitteeById($id);

if (!$committee) {
    setFlash('danger', 'Committee not found.');
    header('Location: ' . BASE_URL . '/pages/committees.php');
    exit;
}

$role    = currentRole();
$userId  = (int)$_SESSION['user_id'];
$isAdmin = in_array($role, ['admin', 'financial_secretary'], true);
$isMember = $isAdmin || isCommitteeMember($userId, $id);

// Only members (and admins) may access the committee
if (!$isMember) {
    setFlash('danger', 'You are not a member of this committee.');
    header('Location: ' . BASE_URL . '/pages/committees.php');
    exit;
}

// Dissolved committees are hidden from non-admins
if ($committee['status'] === 'dissolved' && !$isAdmin) {
    setFlash('warning', 'This committee is no longer available.');
    header('Location: ' . BASE_URL . '/pages/committees.php');
    exit;
}

$pageTitle = htmlspecialchars($committee['name'], ENT_QUOTES);
$members   = getCommitteeMembers($id);
$isChair   = isCommitteeChair($userId, $id);

// Chair actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($isChair && in_array($action, ['complete', 'dissolve'], true)) {
        $newStatus = $action === 'complete' ? 'completed' : 'dissolved';
        getDB()->prepare('UPDATE committees SET status=:s WHERE id=:id')
               ->execute([':s' => $newStatus, ':id' => $id]);
        setFlash('success', 'Committee marked as ' . $newStatus . '.');
        header('Location: committee_detail.php?id=' . $id);
        exit;
    }

    // Upload report (chair only)
    if ($isChair && $action === 'upload_report') {
        $title = trim($_POST['report_title'] ?? '');
        if ($title && !empty($_FILES['report_file']['name'])) {
            $destDir = ROOT_PATH . '/assets/uploads/committee_reports/';
            $up = validateAndSaveUpload($_FILES['report_file'], $destDir);
            if ($up['ok']) {
                addCommitteeReport($id, $userId, $title, $up['filename'], $_FILES['report_file']['name']);
                setFlash('success', 'Report uploaded successfully.');
            } else {
                setFlash('danger', 'Upload failed: ' . $up['error']);
            }
        } else {
            setFlash('danger', 'Please provide a title and select a PDF file.');
        }
        header('Location: committee_detail.php?id=' . $id);
        exit;
    }
}

$reports = ($isMember || $isAdmin) ? getCommitteeReports($id) : [];

$meta     = committeeStatusMeta($committee['status']);
$durEnd   = ($committee['status'] !== 'active' && $committee['end_date']) ? $committee['end_date'] : null;
$duration = committeeDuration($committee['start_date'], $durEnd);

require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-4 bg-light border-bottom">
  <div class="container">
    <a href="<?= BASE_URL ?>/pages/committees.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>All Committees
    </a>
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mt-2">
      <div>
        <h2 class="fw-bold mb-1"><?= htmlspecialchars($committee['name'], ENT_QUOTES) ?></h2>
        <span class="badge bg-<?= $meta['badge'] ?> fs-6">
          <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
        </span>
      </div>
      <?php if ($isAdmin): ?>
        <a href="<?= BASE_URL ?>/admin/committee_view.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">
          <i class="bi bi-gear me-1"></i>Admin View
        </a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="py-5">
  <div class="container">

    <?= renderFlash() ?>

    <div class="row g-4">

      <!-- ── Left: info + members ──────────────────────────── -->
      <div class="col-lg-8">

        <!-- Purpose -->
        <?php if ($committee['purpose']): ?>
        <div class="card shadow-sm mb-4">
          <div class="card-header bg-white py-3">
            <h6 class="fw-bold mb-0"><i class="bi bi-file-text me-2"></i>Mandate</h6>
          </div>
          <div class="card-body">
            <p class="mb-0" style="white-space:pre-wrap"><?= htmlspecialchars($committee['purpose'], ENT_QUOTES) ?></p>
          </div>
        </div>
        <?php endif; ?>

        <!-- Reports -->
        <?php if ($isMember): ?>
        <div class="card shadow-sm mb-4">
          <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
            <h6 class="fw-bold mb-0">
              <i class="bi bi-file-earmark-pdf-fill text-danger me-2"></i>Committee Reports
              <span class="badge bg-danger ms-1"><?= count($reports) ?></span>
            </h6>
            <?php if ($isChair): ?>
              <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#uploadReportModal">
                <i class="bi bi-upload me-1"></i>Upload Report
              </button>
            <?php endif; ?>
          </div>

          <?php if (empty($reports)): ?>
            <div class="card-body text-center py-4 text-muted">
              <i class="bi bi-file-earmark-x fs-2"></i>
              <p class="small mt-2 mb-0">No reports uploaded yet.</p>
            </div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($reports as $r): ?>
              <div class="list-group-item py-3">
                <div class="d-flex align-items-center justify-content-between gap-2">
                  <div>
                    <div class="fw-semibold small">
                      <i class="bi bi-file-earmark-pdf text-danger me-1"></i>
                      <?= htmlspecialchars($r['title'], ENT_QUOTES) ?>
                    </div>
                    <div class="text-muted" style="font-size:.72rem">
                      Uploaded by <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name'], ENT_QUOTES) ?>
                      &middot; <?= date('d M Y', strtotime($r['uploaded_at'])) ?>
                    </div>
                  </div>
                  <a href="<?= BASE_URL ?>/assets/uploads/committee_reports/<?= urlencode($r['filename']) ?>"
                     target="_blank"
                     class="btn btn-sm btn-outline-danger flex-shrink-0"
                     download="<?= htmlspecialchars($r['title'], ENT_QUOTES) ?>.pdf">
                    <i class="bi bi-download me-1"></i>Download
                  </a>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Members -->
        <div class="card shadow-sm">
          <div class="card-header bg-white py-3">
            <h6 class="fw-bold mb-0">
              <i class="bi bi-people-fill me-2"></i>Members
              <span class="badge bg-primary ms-1"><?= count($members) ?></span>
            </h6>
          </div>

          <?php if (empty($members)): ?>
            <div class="card-body text-center py-4 text-muted">
              <i class="bi bi-person-x fs-2"></i>
              <p class="small mt-2 mb-0">No members assigned.</p>
            </div>
          <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($members as $m): ?>
            <div class="list-group-item py-3">
              <div class="d-flex align-items-center justify-content-between gap-2">
                <div>
                  <div class="fw-semibold">
                    <?php if ($m['committee_role'] === 'chair'): ?>
                      <i class="bi bi-person-badge-fill text-warning me-1"></i>
                    <?php else: ?>
                      <i class="bi bi-person me-1 text-muted"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name'], ENT_QUOTES) ?>
                    <?php if ((int)$m['user_id'] === $userId): ?>
                      <span class="badge bg-primary ms-1 small">You</span>
                    <?php endif; ?>
                  </div>
                  <div class="text-muted small mt-1">
                    <?php if ($m['department']): ?>
                      <span><?= htmlspecialchars($m['department'], ENT_QUOTES) ?></span>
                    <?php endif; ?>
                    <?php if ($m['graduation_year']): ?>
                      &middot; Class of <?= (int)$m['graduation_year'] ?>
                    <?php endif; ?>
                    <?php if ($m['state']): ?>
                      &middot; <?= htmlspecialchars($m['state'], ENT_QUOTES) ?>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="text-end flex-shrink-0">
                  <span class="badge bg-<?= $m['committee_role'] === 'chair' ? 'warning text-dark' : 'secondary' ?>">
                    <?= $m['committee_role'] === 'chair' ? 'Chair' : 'Member' ?>
                  </span>
                  <div class="text-muted mt-1" style="font-size:.7rem">
                    Since <?= date('d M Y', strtotime($m['joined_at'])) ?>
                  </div>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ── Right: Summary + chair actions ───────────────── -->
      <div class="col-lg-4">
        <div class="card shadow-sm mb-3">
          <div class="card-header bg-white py-2">
            <h6 class="fw-bold mb-0 small">Summary</h6>
          </div>
          <div class="card-body">
            <div class="d-flex justify-content-between small py-2 border-bottom">
              <span class="text-muted">Start Date</span>
              <span class="fw-semibold"><?= date('d M Y', strtotime($committee['start_date'])) ?></span>
            </div>
            <div class="d-flex justify-content-between small py-2 border-bottom">
              <span class="text-muted">End Date</span>
              <span class="fw-semibold"><?= $committee['end_date'] ? date('d M Y', strtotime($committee['end_date'])) : 'Ongoing' ?></span>
            </div>
            <div class="d-flex justify-content-between small py-2 border-bottom">
              <span class="text-muted">Duration</span>
              <span class="fw-semibold"><?= $duration ?></span>
            </div>
            <div class="d-flex justify-content-between small py-2 border-bottom">
              <span class="text-muted">Members</span>
              <span class="fw-semibold"><?= count($members) ?></span>
            </div>
            <?php
              $chairRow = null;
              foreach ($members as $m) { if ($m['committee_role'] === 'chair') { $chairRow = $m; break; } }
            ?>
            <div class="d-flex justify-content-between small py-2">
              <span class="text-muted">Chair</span>
              <span class="fw-semibold">
                <?= $chairRow ? htmlspecialchars($chairRow['first_name'] . ' ' . $chairRow['last_name'], ENT_QUOTES) : '—' ?>
              </span>
            </div>
          </div>
        </div>

        <!-- Chair actions -->
        <?php if ($isChair && $committee['status'] === 'active'): ?>
        <div class="card shadow-sm border-warning">
          <div class="card-header bg-white py-2">
            <h6 class="fw-bold mb-0 small"><i class="bi bi-person-badge-fill text-warning me-1"></i>Chair Actions</h6>
          </div>
          <div class="card-body d-flex flex-column gap-2">
            <form method="post" onsubmit="return confirm('Mark this committee as completed?')">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="complete">
              <button class="btn btn-info btn-sm w-100">
                <i class="bi bi-flag me-1"></i>Mark as Completed
              </button>
            </form>
            <form method="post" onsubmit="return confirm('Are you sure you want to dissolve this committee? It will be hidden from members.')">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="dissolve">
              <button class="btn btn-outline-danger btn-sm w-100">
                <i class="bi bi-x-circle me-1"></i>Dissolve Committee
              </button>
            </form>
          </div>
        </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</section>

<?php if ($isChair): ?>
<!-- ── Upload Report Modal ─────────────────────────────────── -->
<div class="modal fade" id="uploadReportModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="upload_report">
        <div class="modal-header">
          <h5 class="modal-title fw-bold">
            <i class="bi bi-file-earmark-arrow-up me-2 text-danger"></i>Upload Committee Report
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Report Title <span class="text-danger">*</span></label>
            <input type="text" name="report_title" class="form-control" required
                   placeholder="e.g. Q1 Progress Report 2025">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">PDF File <span class="text-danger">*</span></label>
            <input type="file" name="report_file" class="form-control" required accept="application/pdf,.pdf">
            <div class="form-text">PDF only. Max 10 MB.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">
            <i class="bi bi-upload me-1"></i>Upload Report
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
