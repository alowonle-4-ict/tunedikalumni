<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$db     = getDB();
$userId = (int)$_SESSION['user_id'];

// RSVP toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $eid = (int)($_POST['event_id'] ?? 0);
    $act = $_POST['action'] ?? '';

    if ($eid && $act === 'rsvp') {
        $event = $db->prepare('SELECT * FROM events WHERE id = :id AND is_rsvp = 1 LIMIT 1');
        $event->execute([':id' => $eid]);
        $ev = $event->fetch();

        if ($ev && $ev['status'] === 'upcoming') {
            // Check if already RSVP'd
            $chk = $db->prepare('SELECT id FROM event_rsvps WHERE event_id = :eid AND user_id = :uid');
            $chk->execute([':eid' => $eid, ':uid' => $userId]);
            if ($chk->fetch()) {
                // Un-RSVP
                $db->prepare('DELETE FROM event_rsvps WHERE event_id = :eid AND user_id = :uid')
                   ->execute([':eid' => $eid, ':uid' => $userId]);
                setFlash('info', 'You have cancelled your RSVP.');
            } else {
                // Check capacity
                $count = (int)$db->prepare('SELECT COUNT(*) FROM event_rsvps WHERE event_id = :eid')
                                  ->execute([':eid' => $eid]) ? $db->query("SELECT COUNT(*) FROM event_rsvps WHERE event_id = {$eid}")->fetchColumn() : 0;
                if ($ev['max_rsvp'] && $count >= $ev['max_rsvp']) {
                    setFlash('warning', 'This event is fully booked.');
                } else {
                    $db->prepare('INSERT INTO event_rsvps (event_id, user_id) VALUES (:eid, :uid)')
                       ->execute([':eid' => $eid, ':uid' => $userId]);
                    setFlash('success', 'RSVP confirmed! We look forward to seeing you.');
                }
            }
        }
    }
    redirect(BASE_URL . '/pages/events.php');
}

$events = $db->query(
    "SELECT e.*,
            (SELECT COUNT(*) FROM event_rsvps WHERE event_id = e.id) AS rsvp_count
     FROM events e
     WHERE e.status != 'cancelled'
     ORDER BY FIELD(e.status,'ongoing','upcoming','past'), e.event_date ASC"
)->fetchAll();

// User's RSVPs
$myRsvps = [];
$stmt = $db->prepare('SELECT event_id FROM event_rsvps WHERE user_id = :uid');
$stmt->execute([':uid' => $userId]);
foreach ($stmt->fetchAll() as $r) $myRsvps[] = (int)$r['event_id'];

$statusConfig = [
    'upcoming' => ['badge' => 'primary',   'icon' => 'bi-calendar-event'],
    'ongoing'  => ['badge' => 'success',   'icon' => 'bi-broadcast'],
    'past'     => ['badge' => 'secondary', 'icon' => 'bi-calendar-check'],
];

$pageTitle = 'Events';
require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-4 bg-light border-bottom">
  <div class="container">
    <h2 class="fw-bold mb-0"><i class="bi bi-calendar-event-fill me-2"></i>Events</h2>
    <p class="text-muted small mb-0">Upcoming and past alumni events</p>
  </div>
</section>

<section class="py-5">
  <div class="container">

    <?= renderFlash() ?>

    <?php if (empty($events)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-calendar-x fs-1"></i>
        <p class="mt-3">No events scheduled at the moment.</p>
      </div>
    <?php else: ?>
      <div class="row g-4">
        <?php foreach ($events as $e):
          $cfg       = $statusConfig[$e['status']] ?? $statusConfig['upcoming'];
          $hasRsvpd  = in_array((int)$e['id'], $myRsvps, true);
          $isFull    = $e['max_rsvp'] && $e['rsvp_count'] >= $e['max_rsvp'];
          $canRsvp   = $e['is_rsvp'] && $e['status'] === 'upcoming';
        ?>
        <div class="col-md-6 col-lg-4">
          <div class="card shadow-sm h-100">
            <div class="card-body d-flex flex-column">
              <div class="d-flex justify-content-between align-items-start mb-2">
                <span class="badge bg-<?= $cfg['badge'] ?>">
                  <i class="bi <?= $cfg['icon'] ?> me-1"></i><?= ucfirst($e['status']) ?>
                </span>
                <?php if ($e['is_rsvp'] && $e['status'] === 'upcoming'): ?>
                  <small class="text-muted">
                    <?= $e['rsvp_count'] ?><?= $e['max_rsvp'] ? ' / ' . $e['max_rsvp'] : '' ?> RSVP
                  </small>
                <?php endif; ?>
              </div>

              <h5 class="fw-bold"><?= htmlspecialchars($e['title'], ENT_QUOTES) ?></h5>

              <div class="text-muted small mb-2">
                <i class="bi bi-calendar3 me-1"></i>
                <?= date('d M Y', strtotime($e['event_date'])) ?>
                <?= $e['end_date'] ? ' — ' . date('d M Y', strtotime($e['end_date'])) : '' ?>
              </div>

              <?php if ($e['location']): ?>
                <div class="text-muted small mb-2">
                  <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($e['location'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>

              <?php if ($e['description']): ?>
                <p class="text-muted small flex-grow-1" style="white-space:pre-wrap">
                  <?= htmlspecialchars(mb_substr($e['description'], 0, 160), ENT_QUOTES) ?>
                  <?= mb_strlen($e['description']) > 160 ? '...' : '' ?>
                </p>
              <?php endif; ?>

              <?php if ($canRsvp): ?>
                <form method="post" class="mt-auto pt-2">
                  <?= csrfField() ?>
                  <input type="hidden" name="action"   value="rsvp">
                  <input type="hidden" name="event_id" value="<?= (int)$e['id'] ?>">
                  <?php if ($hasRsvpd): ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                      <i class="bi bi-x-circle me-1"></i>Cancel RSVP
                    </button>
                  <?php elseif ($isFull): ?>
                    <button class="btn btn-secondary btn-sm w-100" disabled>Fully Booked</button>
                  <?php else: ?>
                    <button type="submit" class="btn btn-primary btn-sm w-100">
                      <i class="bi bi-check-circle me-1"></i>RSVP for this Event
                    </button>
                  <?php endif; ?>
                </form>
              <?php elseif ($hasRsvpd && $e['status'] !== 'past'): ?>
                <div class="mt-auto pt-2">
                  <span class="badge bg-success w-100 py-2">
                    <i class="bi bi-check-circle me-1"></i>You are attending
                  </span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
