<?php
require_once dirname(__DIR__) . '/config/app.php';

$pageTitle = 'Manage Positions';
$activeNav = 'positions';

require_once __DIR__ . '/includes/nec_header.php';

$db        = getDB();
$createdBy = (int)currentUserId();

// ── POST ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // ── Create position ──────────────────────────────────────
    if ($action === 'create') {
        $title    = trim($_POST['title'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $appStart = trim($_POST['application_start'] ?? '');
        $appEnd   = trim($_POST['application_end']   ?? '');
        $votStart = trim($_POST['voting_start']      ?? '');
        $votEnd   = trim($_POST['voting_end']        ?? '');

        $errors = [];
        if (!$title) $errors[] = 'Position title is required.';
        if (!$appStart || !$appEnd || !$votStart || !$votEnd) $errors[] = 'All date fields are required.';
        if ($appStart && $appEnd   && $appStart >= $appEnd)   $errors[] = 'Application end must be after start.';
        if ($appEnd   && $votStart && $appEnd   > $votStart)  $errors[] = 'Voting start must be after application end.';
        if ($votStart && $votEnd   && $votStart >= $votEnd)   $errors[] = 'Voting end must be after voting start.';

        if ($errors) {
            setFlash('error', implode('<br>', $errors));
        } else {
            $db->prepare(
                'INSERT INTO election_positions
                 (title, description, application_start, application_end, voting_start, voting_end, created_by)
                 VALUES (:t, :d, :as, :ae, :vs, :ve, :cb)'
            )->execute([
                ':t'  => $title,
                ':d'  => $desc ?: null,
                ':as' => $appStart,
                ':ae' => $appEnd,
                ':vs' => $votStart,
                ':ve' => $votEnd,
                ':cb' => $createdBy,
            ]);
            setFlash('success',
                '<i class="bi bi-check-circle-fill me-2"></i>Position "<strong>'
                . htmlspecialchars($title, ENT_QUOTES) . '</strong>" created.'
            );
        }
        redirect(BASE_URL . '/nec/positions.php');
    }

    // ── Delete position ──────────────────────────────────────
    if ($action === 'delete') {
        $id = (int)($_POST['position_id'] ?? 0);
        if ($id) {
            $stmt = $db->prepare('SELECT title FROM election_positions WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            $db->prepare('DELETE FROM election_positions WHERE id = :id')->execute([':id' => $id]);
            setFlash('success', 'Position "' . htmlspecialchars($row['title'] ?? '', ENT_QUOTES) . '" deleted.');
        }
        redirect(BASE_URL . '/nec/positions.php');
    }

    // ── Publish candidates ───────────────────────────────────
    if ($action === 'publish_candidates') {
        $id = (int)($_POST['position_id'] ?? 0);
        if ($id) {
            // Must have at least 2 approved candidates to publish
            $count = $db->prepare(
                'SELECT COUNT(*) FROM election_applications WHERE position_id = :pid AND status = "approved"'
            );
            $count->execute([':pid' => $id]);
            if ((int)$count->fetchColumn() < 2) {
                setFlash('error', 'You need at least 2 approved candidates before publishing.');
            } else {
                $db->prepare('UPDATE election_positions SET candidates_published = 1 WHERE id = :id')
                   ->execute([':id' => $id]);
                setFlash('success', '<i class="bi bi-megaphone-fill me-2"></i>Candidates published. Members can now see the candidate list.');
            }
        }
        redirect(BASE_URL . '/nec/positions.php');
    }

    // ── Edit position ────────────────────────────────────────
    if ($action === 'edit') {
        $id       = (int)($_POST['position_id'] ?? 0);
        $title    = trim($_POST['title'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $appStart = trim($_POST['application_start'] ?? '');
        $appEnd   = trim($_POST['application_end']   ?? '');
        $votStart = trim($_POST['voting_start']      ?? '');
        $votEnd   = trim($_POST['voting_end']        ?? '');

        if ($id && $title) {
            $db->prepare(
                'UPDATE election_positions
                 SET title=:t, description=:d, application_start=:as, application_end=:ae,
                     voting_start=:vs, voting_end=:ve
                 WHERE id=:id'
            )->execute([
                ':t'  => $title,
                ':d'  => $desc ?: null,
                ':as' => $appStart,
                ':ae' => $appEnd,
                ':vs' => $votStart,
                ':ve' => $votEnd,
                ':id' => $id,
            ]);
            setFlash('success', 'Position updated.');
        }
        redirect(BASE_URL . '/nec/positions.php');
    }
}

$positions = getAllPositions();
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-list-columns-reverse me-2"></i>Election Positions</h4>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
    <i class="bi bi-plus-lg me-1"></i>New Position
  </button>
</div>

<?= renderFlash() ?>

<?php if ($positions): ?>
  <div class="row g-4">
    <?php foreach ($positions as $p):
      $state = electionState($p);
      $meta  = electionStateMeta($state);
      $canPublish  = $state === 'under_review' && !$p['candidates_published'];
      $isPublished = (bool)$p['candidates_published'];
    ?>
    <div class="col-md-6 col-xl-4">
      <div class="card h-100">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-start">
          <div>
            <h6 class="fw-bold mb-1"><?= htmlspecialchars($p['title'], ENT_QUOTES) ?></h6>
            <span class="badge bg-<?= $meta['badge'] ?>">
              <i class="bi <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?>
            </span>
            <?php if ($isPublished): ?>
              <span class="badge bg-success ms-1"><i class="bi bi-megaphone-fill me-1"></i>Published</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="card-body">
          <?php if ($p['description']): ?>
            <p class="text-muted small mb-3"><?= htmlspecialchars($p['description'], ENT_QUOTES) ?></p>
          <?php endif; ?>

          <div class="row g-2 text-center mb-3">
            <div class="col-4">
              <div class="p-2 bg-light rounded">
                <div class="fw-bold"><?= (int)$p['total_applicants'] ?></div>
                <div style="font-size:.7rem" class="text-muted">Applicants</div>
              </div>
            </div>
            <div class="col-4">
              <div class="p-2 bg-light rounded">
                <div class="fw-bold"><?= (int)$p['approved_candidates'] ?></div>
                <div style="font-size:.7rem" class="text-muted">Candidates</div>
              </div>
            </div>
            <div class="col-4">
              <div class="p-2 bg-light rounded">
                <div class="fw-bold"><?= number_format((int)$p['total_votes']) ?></div>
                <div style="font-size:.7rem" class="text-muted">Votes</div>
              </div>
            </div>
          </div>

          <table class="table table-sm table-borderless mb-0" style="font-size:.8rem">
            <tr>
              <td class="text-muted ps-0">Applications</td>
              <td><?= formatDate($p['application_start'], 'd M Y H:i') ?> →
                  <?= formatDate($p['application_end'],   'd M Y H:i') ?></td>
            </tr>
            <tr>
              <td class="text-muted ps-0">Voting</td>
              <td><?= formatDate($p['voting_start'], 'd M Y H:i') ?> →
                  <?= formatDate($p['voting_end'],   'd M Y H:i') ?></td>
            </tr>
          </table>
        </div>

        <div class="card-footer bg-transparent d-flex flex-wrap gap-1">
          <a href="applications.php?position_id=<?= $p['id'] ?>"
             class="btn btn-sm btn-outline-primary">
            <i class="bi bi-people-fill me-1"></i>Applicants
          </a>

          <?php if ($canPublish): ?>
            <form method="POST" class="d-inline">
              <?= csrfField() ?>
              <input type="hidden" name="action"      value="publish_candidates">
              <input type="hidden" name="position_id" value="<?= $p['id'] ?>">
              <button type="submit" class="btn btn-sm btn-success"
                      data-confirm="Publish candidates for this position? Members will be able to view them.">
                <i class="bi bi-megaphone-fill me-1"></i>Publish Candidates
              </button>
            </form>
          <?php endif; ?>

          <!-- Edit button -->
          <button class="btn btn-sm btn-outline-secondary"
                  data-bs-toggle="modal" data-bs-target="#editModal"
                  data-id="<?= $p['id'] ?>"
                  data-title="<?= htmlspecialchars($p['title'], ENT_QUOTES) ?>"
                  data-description="<?= htmlspecialchars($p['description'] ?? '', ENT_QUOTES) ?>"
                  data-app-start="<?= substr($p['application_start'], 0, 16) ?>"
                  data-app-end="<?= substr($p['application_end'], 0, 16) ?>"
                  data-vot-start="<?= substr($p['voting_start'], 0, 16) ?>"
                  data-vot-end="<?= substr($p['voting_end'], 0, 16) ?>">
            <i class="bi bi-pencil"></i>
          </button>

          <!-- Delete (only if no votes cast) -->
          <?php if ((int)$p['total_votes'] === 0): ?>
            <form method="POST" class="d-inline">
              <?= csrfField() ?>
              <input type="hidden" name="action"      value="delete">
              <input type="hidden" name="position_id" value="<?= $p['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger"
                      data-confirm="Delete this position and all its applications?">
                <i class="bi bi-trash"></i>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="card">
    <div class="card-body text-center py-5">
      <i class="bi bi-list-columns-reverse fs-1 text-muted"></i>
      <h5 class="fw-bold mt-3">No positions yet</h5>
      <p class="text-muted">Create your first election position to get started.</p>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
        <i class="bi bi-plus-lg me-1"></i>Create Position
      </button>
    </div>
  </div>
<?php endif; ?>


<!-- ── Create Modal ───────────────────────────────────────────── -->
<div class="modal fade" id="createModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create">
        <div class="modal-header">
          <h5 class="modal-title fw-bold">
            <i class="bi bi-plus-circle-fill me-2 text-primary"></i>New Election Position
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Position Title <span class="text-danger">*</span></label>
              <input type="text" name="title" class="form-control"
                     placeholder="e.g. President, General Secretary, Treasurer" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Description</label>
              <textarea name="description" class="form-control" rows="2"
                        placeholder="Briefly describe the role and responsibilities..."></textarea>
            </div>
            <div class="col-12"><hr class="my-1"><h6 class="fw-semibold text-muted small text-uppercase">Application Period</h6></div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Application Opens <span class="text-danger">*</span></label>
              <input type="datetime-local" name="application_start" class="form-control" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Application Closes <span class="text-danger">*</span></label>
              <input type="datetime-local" name="application_end" class="form-control" required>
            </div>
            <div class="col-12"><hr class="my-1"><h6 class="fw-semibold text-muted small text-uppercase">Voting Period</h6></div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Voting Opens <span class="text-danger">*</span></label>
              <input type="datetime-local" name="voting_start" class="form-control" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Voting Closes <span class="text-danger">*</span></label>
              <input type="datetime-local" name="voting_end" class="form-control" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Create Position
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── Edit Modal ─────────────────────────────────────────────── -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action"      value="edit">
        <input type="hidden" name="position_id" id="edit-id">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit Position</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Position Title</label>
              <input type="text" name="title" id="edit-title" class="form-control" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Description</label>
              <textarea name="description" id="edit-description" class="form-control" rows="2"></textarea>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Application Opens</label>
              <input type="datetime-local" name="application_start" id="edit-app-start" class="form-control" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Application Closes</label>
              <input type="datetime-local" name="application_end" id="edit-app-end" class="form-control" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Voting Opens</label>
              <input type="datetime-local" name="voting_start" id="edit-vot-start" class="form-control" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label fw-semibold">Voting Closes</label>
              <input type="datetime-local" name="voting_end" id="edit-vot-end" class="form-control" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('editModal').addEventListener('show.bs.modal', function(e) {
  var btn = e.relatedTarget;
  document.getElementById('edit-id').value          = btn.dataset.id;
  document.getElementById('edit-title').value       = btn.dataset.title;
  document.getElementById('edit-description').value = btn.dataset.description;
  document.getElementById('edit-app-start').value   = btn.dataset.appStart;
  document.getElementById('edit-app-end').value     = btn.dataset.appEnd;
  document.getElementById('edit-vot-start').value   = btn.dataset.votStart;
  document.getElementById('edit-vot-end').value     = btn.dataset.votEnd;
});
</script>

<?php require_once __DIR__ . '/includes/nec_footer.php'; ?>
