<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/election_functions.php';

$userId = (int)currentUser()['id'];

if (getSetting('allow_member_nominations', '0') !== '1') {
    setFlash('danger', 'Member nominations are not currently enabled.');
    redirect(BASE_URL . '/pages/elections.php');
}

$posId = (int)($_GET['position_id'] ?? $_POST['position_id'] ?? 0);
if ($posId <= 0) {
    redirect(BASE_URL . '/pages/elections.php');
}

$pos = getPositionById($posId);
if (!$pos || electionState($pos) !== 'applications_open') {
    setFlash('danger', 'Nominations are not open for this position.');
    redirect(BASE_URL . '/pages/elections.php');
}

$db = getDB();

// ── POST: submit / update nomination ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $nomineeId = (int)($_POST['nominee_id'] ?? 0);
    $message   = trim($_POST['message'] ?? '');

    if ($nomineeId <= 0 || $nomineeId === $userId) {
        setFlash('danger', 'Please select a valid member to nominate (you cannot nominate yourself).');
        redirect(BASE_URL . '/pages/nominate.php?position_id=' . $posId);
    }

    // Verify nominee is a registered active user
    $chk = $db->prepare('SELECT id FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
    $chk->execute([':id' => $nomineeId]);
    if (!$chk->fetch()) {
        setFlash('danger', 'Selected member not found.');
        redirect(BASE_URL . '/pages/nominate.php?position_id=' . $posId);
    }

    try {
        $db->prepare(
            'INSERT INTO election_nominations (position_id, nominator_id, nominee_id, message)
             VALUES (:pid, :nomr, :nee, :msg)
             ON DUPLICATE KEY UPDATE nominee_id = :nee2, message = :msg2'
        )->execute([
            ':pid'  => $posId,
            ':nomr' => $userId,
            ':nee'  => $nomineeId,
            ':msg'  => $message ?: null,
            ':nee2' => $nomineeId,
            ':msg2' => $message ?: null,
        ]);
        setFlash('success', 'Your nomination has been recorded successfully.');
    } catch (PDOException $e) {
        error_log('Nomination submit error: ' . $e->getMessage());
        setFlash('danger', 'An error occurred. Please try again.');
    }

    redirect(BASE_URL . '/pages/nomination_results.php?position_id=' . $posId);
}

// ── GET: show nomination form ────────────────────────────────────
$myNomination = getUserNomination($userId, $posId);

// All registered active members except current user
$membersStmt = $db->prepare(
    'SELECT u.id, u.first_name, u.last_name,
            (SELECT membership_id FROM memberships WHERE user_id = u.id AND status = "active" LIMIT 1) AS membership_id
     FROM users u
     WHERE u.role = "member" AND u.is_active = 1 AND u.id != :uid
     ORDER BY u.first_name, u.last_name'
);
$membersStmt->execute([':uid' => $userId]);
$members = $membersStmt->fetchAll();

$pageTitle = 'Nominate a Member';
require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-5 bg-light border-bottom">
  <div class="container">
    <a href="<?= BASE_URL ?>/pages/elections.php" class="text-decoration-none text-muted small">
      <i class="bi bi-arrow-left me-1"></i>Back to Elections
    </a>
    <h2 class="fw-bold mt-2 mb-1">
      <i class="bi bi-person-heart me-2 text-primary"></i>Nominate a Member
    </h2>
    <p class="text-muted mb-0">
      Position: <strong><?= htmlspecialchars($pos['title'], ENT_QUOTES) ?></strong>
      &nbsp;&middot;&nbsp;
      Applications close: <strong><?= date('d M Y', strtotime($pos['application_end'])) ?></strong>
    </p>
  </div>
</section>

<section class="py-5">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-6">

        <?= renderFlash() ?>

        <?php if ($myNomination): ?>
          <div class="alert alert-info d-flex align-items-start gap-2 mb-4">
            <i class="bi bi-person-check-fill fs-5 mt-1 flex-shrink-0"></i>
            <div>
              You currently nominated
              <strong><?= htmlspecialchars($myNomination['nominee_first'] . ' ' . $myNomination['nominee_last'], ENT_QUOTES) ?></strong>.
              Submitting this form will update your nomination.
            </div>
          </div>
        <?php endif; ?>

        <div class="card shadow-sm">
          <div class="card-body">
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="position_id" value="<?= $posId ?>">

              <div class="mb-3">
                <label class="form-label fw-semibold">
                  Member to Nominate <span class="text-danger">*</span>
                </label>
                <select name="nominee_id" class="form-select" required>
                  <option value="">— Choose a member —</option>
                  <?php foreach ($members as $m): ?>
                    <option value="<?= $m['id'] ?>"
                      <?= ($myNomination && (int)$myNomination['nominee_id'] === (int)$m['id']) ? 'selected' : '' ?>>
                      <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name'], ENT_QUOTES) ?>
                      <?= $m['membership_id'] ? ' (' . htmlspecialchars($m['membership_id'], ENT_QUOTES) . ')' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">You cannot nominate yourself. Each member may nominate one person per position.</div>
              </div>

              <div class="mb-4">
                <label class="form-label fw-semibold">
                  Reason <span class="text-muted fw-normal">(optional)</span>
                </label>
                <textarea name="message" class="form-control" rows="4"
                  placeholder="Why are you nominating this person? What makes them a good fit for this position?"><?= htmlspecialchars($myNomination['message'] ?? '', ENT_QUOTES) ?></textarea>
              </div>

              <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary">
                  <i class="bi bi-person-heart me-1"></i>
                  <?= $myNomination ? 'Update My Nomination' : 'Submit Nomination' ?>
                </button>
                <a href="<?= BASE_URL ?>/pages/elections.php" class="btn btn-outline-secondary">Cancel</a>
              </div>
            </form>
          </div>
        </div>

        <div class="mt-3 text-center">
          <a href="<?= BASE_URL ?>/pages/nomination_results.php?position_id=<?= $posId ?>"
             class="btn btn-link text-muted small">
            <i class="bi bi-bar-chart me-1"></i>View nomination results for this position
          </a>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
