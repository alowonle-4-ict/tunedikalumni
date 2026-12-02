<?php
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();

$user   = currentUser();
$isDemo = !empty($user['is_demo']);

$db     = getDB();
$search = trim($_GET['q']    ?? '');
$state  = trim($_GET['state'] ?? '');
$dept   = trim($_GET['dept']  ?? '');
$year   = (int)($_GET['year'] ?? 0);
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 18;
$offset = ($page - 1) * $limit;

$where  = ['m.status = "active"'];
$params = [];

if ($isDemo) {
    // Demo account: only ever see its own record, never other members
    $where[]        = 'u.id = :selfId';
    $params[':selfId'] = (int)$user['id'];
} else {
    if ($search) {
        $where[]           = '(u.first_name LIKE :q OR u.last_name LIKE :q OR u.department LIKE :q)';
        $params[':q']      = '%' . $search . '%';
    }
    if ($state) {
        $where[]           = 'u.state = :state';
        $params[':state']  = $state;
    }
    if ($dept) {
        $where[]           = 'u.department LIKE :dept';
        $params[':dept']   = '%' . $dept . '%';
    }
    if ($year) {
        $where[]           = 'u.graduation_year = :year';
        $params[':year']   = $year;
    }
}

$whereClause = 'WHERE ' . implode(' AND ', $where);

$totalStmt = $db->prepare(
    "SELECT COUNT(*) FROM users u JOIN memberships m ON m.user_id = u.id {$whereClause}"
);
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $limit));

$stmt = $db->prepare(
    "SELECT u.id, u.first_name, u.last_name, u.state, u.country,
            u.department, u.graduation_year, u.profile_picture,
            u.current_job_role,
            m.membership_id
     FROM users u JOIN memberships m ON m.user_id = u.id
     {$whereClause}
     ORDER BY u.first_name, u.last_name
     LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim',  $limit,  \PDO::PARAM_INT);
$stmt->bindValue(':off',  $offset, \PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll();

$states = nigerianStates();

$pageTitle = 'Member Directory';
require_once ROOT_PATH . '/includes/header.php';
?>

<section class="py-4 bg-light border-bottom">
  <div class="container">
    <h2 class="fw-bold mb-1"><i class="bi bi-people-fill me-2"></i>Member Directory</h2>
    <p class="text-muted small mb-0">
      <?= $isDemo ? 'Showing your own profile only' : number_format($total) . ' active members' ?>
    </p>
  </div>
</section>

<section class="py-4">
  <div class="container">

    <?php if ($isDemo): ?>
      <div class="alert alert-secondary small mb-4">
        <i class="bi bi-lock-fill me-1"></i>The demo account can only view its own directory entry, not other members.
      </div>
    <?php else: ?>
    <!-- Filters -->
    <form method="get" class="card shadow-sm mb-4">
      <div class="card-body">
        <div class="row g-2">
          <div class="col-12 col-md-4">
            <input type="text" name="q" class="form-control"
                   placeholder="Search by name or department..."
                   value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
          </div>
          <div class="col-12 col-md-3">
            <select name="state" class="form-select">
              <option value="">All States</option>
              <?php foreach ($states as $s): ?>
                <option value="<?= htmlspecialchars($s, ENT_QUOTES) ?>"
                  <?= $state === $s ? 'selected' : '' ?>>
                  <?= htmlspecialchars($s, ENT_QUOTES) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-2">
            <select name="year" class="form-select">
              <option value="">All Years</option>
              <?php foreach (graduationYears() as $y): ?>
                <option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-primary w-100">
              <i class="bi bi-search me-1"></i>Search
            </button>
          </div>
          <?php if ($search || $state || $year): ?>
            <div class="col-12 col-md-1">
              <a href="directory.php" class="btn btn-outline-secondary w-100" title="Clear filters">
                <i class="bi bi-x-lg"></i>
              </a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </form>
    <?php endif; ?>

    <?= renderFlash() ?>

    <?php if (empty($members)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-person-x fs-1"></i>
        <p class="mt-3">No members found matching your search.</p>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($members as $m): ?>
          <div class="col-12 col-sm-6 col-md-4 col-lg-3">
            <div class="card shadow-sm h-100 text-center p-3">
              <img src="<?= htmlspecialchars(userAvatarUrl($m), ENT_QUOTES) ?>"
                   alt="<?= htmlspecialchars($m['first_name'], ENT_QUOTES) ?>"
                   class="rounded-circle mx-auto mb-2"
                   style="width:64px;height:64px;object-fit:cover;border:2px solid var(--bs-primary)">
              <div class="fw-bold small">
                <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name'], ENT_QUOTES) ?>
              </div>
              <?php if (!empty($m['current_job_role'])): ?>
                <div class="text-primary" style="font-size:.72rem;font-weight:600">
                  <i class="bi bi-briefcase me-1"></i><?= htmlspecialchars($m['current_job_role'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
              <?php if ($m['membership_id']): ?>
                <div class="text-muted" style="font-size:.7rem">
                  <?= htmlspecialchars($m['membership_id'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
              <?php if ($m['department']): ?>
                <div class="text-muted small mt-1">
                  <i class="bi bi-book me-1"></i><?= htmlspecialchars($m['department'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
              <?php if ($m['graduation_year']): ?>
                <div class="text-muted small">
                  <i class="bi bi-mortarboard me-1"></i>Class of <?= $m['graduation_year'] ?>
                </div>
              <?php endif; ?>
              <?php if ($m['state']): ?>
                <div class="text-muted small">
                  <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($m['state'], ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($pages > 1): ?>
        <nav class="mt-4">
          <ul class="pagination justify-content-center flex-wrap">
            <?php
              $qs = http_build_query(array_filter(['q' => $search, 'state' => $state, 'year' => $year ?: '']));
              for ($i = 1; $i <= $pages; $i++):
            ?>
              <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="?<?= $qs ?>&page=<?= $i ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
      <?php endif; ?>
    <?php endif; ?>

  </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
