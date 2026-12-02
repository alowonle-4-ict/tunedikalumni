<?php
require_once dirname(__DIR__) . '/config/app.php';
requireAdmin();

// Template download — before admin_header so nothing else is buffered into the file
if (isset($_GET['template'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="bulk_users_template.csv"');
    echo "First Name,Last Name,Phone\r\n";
    echo "Jane,Doe,08012345678\r\n";
    exit;
}

$pageTitle = 'Bulk Upload Users';
$activeNav = 'bulk_upload';

$db = getDB();
$created = 0;
$skipped = [];
$showResults = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    ensureBulkUploadSchema();

    $file = $_FILES['csv_file'] ?? null;

    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        setFlash('danger', 'Please select a CSV file to upload.');
        redirect(BASE_URL . '/admin/bulk_upload_users.php');
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        setFlash('danger', 'Upload error. Please try again.');
        redirect(BASE_URL . '/admin/bulk_upload_users.php');
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
        setFlash('danger', 'Only .csv files are accepted.');
        redirect(BASE_URL . '/admin/bulk_upload_users.php');
    } else {
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) {
            setFlash('danger', 'Could not read the uploaded file.');
            redirect(BASE_URL . '/admin/bulk_upload_users.php');
        }

        $rows      = [];
        $rowNum    = 0;
        $firstRow  = true;
        while (($row = fgetcsv($handle)) !== false) {
            $rowNum++;
            if ($firstRow) {
                $firstRow = false;
                // Skip a detected header row (first cell contains "first")
                if (stripos($row[0] ?? '', 'first') !== false) {
                    continue;
                }
            }
            $rows[] = ['num' => $rowNum, 'data' => $row];
        }
        fclose($handle);

        $seenPhones = [];
        $showResults = true;

        $db->beginTransaction();
        try {
            foreach ($rows as $r) {
                $row       = $r['data'];
                $firstName = trim($row[0] ?? '');
                $lastName  = trim($row[1] ?? '');
                $phone     = preg_replace('/[^0-9+]/', '', trim($row[2] ?? ''));

                if ($firstName === '' && $lastName === '' && $phone === '') {
                    continue; // blank row
                }
                if ($firstName === '' || $lastName === '') {
                    $skipped[] = "Row {$r['num']}: missing first or last name.";
                    continue;
                }
                if ($phone === '') {
                    $skipped[] = "Row {$r['num']}: missing phone number.";
                    continue;
                }
                if (isset($seenPhones[$phone])) {
                    $skipped[] = "Row {$r['num']}: duplicate phone {$phone} in this file.";
                    continue;
                }

                $stmt = $db->prepare('SELECT id FROM users WHERE phone = :ph LIMIT 1');
                $stmt->execute([':ph' => $phone]);
                if ($stmt->fetch()) {
                    $skipped[] = "Row {$r['num']}: phone {$phone} already exists.";
                    continue;
                }

                $seenPhones[$phone] = true;
                bulkCreateUser($db, $firstName, $lastName, $phone);
                $created++;
            }

            $db->commit();
            auditLog('bulk_user_upload', "Created {$created} users via bulk upload, skipped " . count($skipped));
        } catch (\PDOException $e) {
            $db->rollBack();
            error_log('Bulk upload error: ' . $e->getMessage());
            setFlash('danger', 'An error occurred during upload. No users were created.');
            $showResults = false;
        }
    }
}

require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
  <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Bulk Upload Users</h4>
  <a href="<?= BASE_URL ?>/admin/bulk_upload_users.php?template=1" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-download me-1"></i>Download CSV Template
  </a>
</div>

<?= renderFlash() ?>

<?php if ($showResults): ?>
  <div class="card mb-4">
    <div class="card-body">
      <h6 class="fw-bold mb-3">Upload Results</h6>
      <p class="mb-2">
        <span class="badge bg-success me-2"><?= $created ?> created</span>
        <span class="badge bg-warning text-dark"><?= count($skipped) ?> skipped</span>
      </p>
      <?php if ($skipped): ?>
        <div class="alert alert-warning mb-0" style="max-height:260px;overflow-y:auto">
          <ul class="mb-0 ps-3 small">
            <?php foreach ($skipped as $s): ?>
              <li><?= htmlspecialchars($s, ENT_QUOTES) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <p class="text-muted small">
      Upload a CSV file with columns <strong>First Name, Last Name, Phone</strong> (in that order — a header
      row is optional and will be detected automatically). Each new account is created with the default
      password <code>12345678</code>; the member logs in with their <strong>phone number</strong> and is
      required to set their own email address and password before they can do anything else. From then on
      they log in with their email.
    </p>
    <form method="POST" enctype="multipart/form-data" class="mt-3">
      <?= csrfField() ?>
      <div class="mb-3">
        <label class="form-label fw-semibold">CSV File</label>
        <input type="file" name="csv_file" class="form-control" accept=".csv" required>
      </div>
      <button type="submit" class="btn btn-primary">
        <i class="bi bi-upload me-1"></i>Upload & Create Users
      </button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
