<?php
/**
 * TUNEDIK — Process election application submission.
 * POST-only handler; redirects back to elections.php.
 */
require_once dirname(__DIR__) . '/config/app.php';
requireLogin();
require_once ROOT_PATH . '/includes/election_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/pages/elections.php');
    exit;
}

verifyCsrf($_POST['csrf_token'] ?? '');

$userId   = (int)$_SESSION['user_id'];
$posId    = (int)($_POST['position_id'] ?? 0);
$manifesto = trim($_POST['manifesto'] ?? '');

$redirect = BASE_URL . '/pages/elections.php';

// Validate
if ($posId <= 0 || $manifesto === '') {
    setFlash('danger', 'Invalid application. Please fill in your manifesto.');
    header('Location: ' . $redirect);
    exit;
}

// Must be active member (unless admin has opened applications to unpaid members)
$allowUnpaidApply = getSetting('allow_unpaid_election_apply', '0') === '1';
if (!$allowUnpaidApply && !isActiveMember($userId)) {
    setFlash('danger', 'Only active members can apply to stand for election.');
    header('Location: ' . $redirect);
    exit;
}

// Position must exist and be in applications_open state
$pos = getPositionById($posId);
if (!$pos || electionState($pos) !== 'applications_open') {
    setFlash('danger', 'Applications are not open for this position.');
    header('Location: ' . $redirect);
    exit;
}

// One application per user (across all non-rejected)
if (userHasActiveApplication($userId)) {
    setFlash('warning', 'You already have an active application for another position. You can only hold one at a time.');
    header('Location: ' . $redirect);
    exit;
}

// No duplicate application to same position
if (userAppliedToPosition($userId, $posId)) {
    setFlash('warning', 'You have already applied to this position.');
    header('Location: ' . $redirect);
    exit;
}

// Insert
try {
    $db = getDB();
    $db->prepare(
        'INSERT INTO election_applications (user_id, position_id, manifesto, status)
         VALUES (:uid, :pid, :m, "pending")'
    )->execute([':uid' => $userId, ':pid' => $posId, ':m' => $manifesto]);

    setFlash('success', 'Your application has been submitted and is pending NEC review.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        setFlash('warning', 'You have already applied to this position.');
    } else {
        error_log('Election apply error: ' . $e->getMessage());
        setFlash('danger', 'An error occurred. Please try again.');
    }
}

header('Location: ' . $redirect);
exit;
