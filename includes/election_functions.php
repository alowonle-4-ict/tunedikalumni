<?php
/**
 * TUNEDIK — Election Management Helper Functions
 */

// ═══════════════════════════════════════════════════════════════
// POSITION STATE MACHINE
// ═══════════════════════════════════════════════════════════════

/**
 * Compute the current state of a position from its date columns.
 * Returns one of: upcoming | applications_open | under_review |
 *                 candidates_announced | voting_open | ended
 */
function electionState(array $p): string
{
    $now = time();
    if ($now < strtotime($p['application_start'])) return 'upcoming';
    if ($now <= strtotime($p['application_end']))   return 'applications_open';
    if (!$p['candidates_published'])               return 'under_review';
    if ($now < strtotime($p['voting_start']))       return 'candidates_announced';
    if ($now <= strtotime($p['voting_end']))        return 'voting_open';
    return 'ended';
}

/** Human-readable label + Bootstrap badge colour for each state. */
function electionStateMeta(string $state): array
{
    return [
        'upcoming'             => ['label' => 'Upcoming',            'badge' => 'secondary', 'icon' => 'bi-clock'],
        'applications_open'    => ['label' => 'Apply Now',           'badge' => 'primary',   'icon' => 'bi-pencil-square'],
        'under_review'         => ['label' => 'Under Review',        'badge' => 'warning',   'icon' => 'bi-hourglass-split'],
        'candidates_announced' => ['label' => 'Voting Soon',         'badge' => 'info',      'icon' => 'bi-megaphone-fill'],
        'voting_open'          => ['label' => 'Vote Now',            'badge' => 'success',   'icon' => 'bi-ballot-fill'],
        'ended'                => ['label' => 'Election Ended',      'badge' => 'dark',      'icon' => 'bi-flag-fill'],
    ][$state] ?? ['label' => ucfirst($state), 'badge' => 'secondary', 'icon' => 'bi-circle'];
}

// ═══════════════════════════════════════════════════════════════
// ELIGIBILITY CHECKS
// ═══════════════════════════════════════════════════════════════

/** Is the user an active member (membership status = active)? */
function isActiveMember(int $userId): bool
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM memberships WHERE user_id = :uid AND status = "active"'
    );
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Can this user apply to any more positions?
 * Rule: only ONE non-rejected application allowed at a time.
 */
function userHasActiveApplication(int $userId): bool
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM election_applications
         WHERE user_id = :uid AND status IN ("pending","approved")'
    );
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** Has the user already applied to this specific position? */
function userAppliedToPosition(int $userId, int $positionId): ?array
{
    $stmt = getDB()->prepare(
        'SELECT * FROM election_applications
         WHERE user_id = :uid AND position_id = :pid LIMIT 1'
    );
    $stmt->execute([':uid' => $userId, ':pid' => $positionId]);
    return $stmt->fetch() ?: null;
}

/** Has this voter already voted for this position? */
function hasVoted(int $voterId, int $positionId): bool
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM election_votes
         WHERE voter_id = :vid AND position_id = :pid'
    );
    $stmt->execute([':vid' => $voterId, ':pid' => $positionId]);
    return (int)$stmt->fetchColumn() > 0;
}

// ═══════════════════════════════════════════════════════════════
// DATA FETCHERS
// ═══════════════════════════════════════════════════════════════

function getAllPositions(): array
{
    return getDB()->query(
        'SELECT ep.*, u.first_name AS creator_first, u.last_name AS creator_last,
                (SELECT COUNT(*) FROM election_applications WHERE position_id = ep.id) AS total_applicants,
                (SELECT COUNT(*) FROM election_applications WHERE position_id = ep.id AND status = "approved") AS approved_candidates,
                (SELECT COUNT(*) FROM election_votes WHERE position_id = ep.id) AS total_votes
         FROM election_positions ep
         JOIN users u ON u.id = ep.created_by
         ORDER BY ep.voting_start DESC'
    )->fetchAll();
}

function getPositionById(int $id): ?array
{
    $stmt = getDB()->prepare(
        'SELECT ep.*, u.first_name AS creator_first, u.last_name AS creator_last
         FROM election_positions ep
         JOIN users u ON u.id = ep.created_by
         WHERE ep.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function getApprovedCandidates(int $positionId): array
{
    $stmt = getDB()->prepare(
        'SELECT ea.*, u.first_name, u.last_name, u.email, u.state, u.country,
                u.department, u.graduation_year, m.membership_id,
                (SELECT COUNT(*) FROM election_votes WHERE application_id = ea.id) AS vote_count
         FROM election_applications ea
         JOIN users u ON u.id = ea.user_id
         LEFT JOIN memberships m ON m.user_id = ea.user_id
         WHERE ea.position_id = :pid AND ea.status = "approved"
         ORDER BY u.first_name, u.last_name'
    );
    $stmt->execute([':pid' => $positionId]);
    return $stmt->fetchAll();
}

function getPositionResults(int $positionId): array
{
    $stmt = getDB()->prepare(
        'SELECT ea.id AS application_id, ea.manifesto,
                u.first_name, u.last_name, u.state,
                m.membership_id,
                (SELECT COUNT(*) FROM election_votes WHERE application_id = ea.id) AS vote_count
         FROM election_applications ea
         JOIN users u ON u.id = ea.user_id
         LEFT JOIN memberships m ON m.user_id = ea.user_id
         WHERE ea.position_id = :pid AND ea.status = "approved"
         ORDER BY vote_count DESC'
    );
    $stmt->execute([':pid' => $positionId]);
    return $stmt->fetchAll();
}

// ═══════════════════════════════════════════════════════════════
// WINNER NOTIFICATION EMAIL
// ═══════════════════════════════════════════════════════════════

// ═══════════════════════════════════════════════════════════════
// NOMINATION HELPERS
// ═══════════════════════════════════════════════════════════════

/** Get the nomination a user submitted for a specific position, or null. */
function getUserNomination(int $userId, int $positionId): ?array
{
    $stmt = getDB()->prepare(
        'SELECT en.*, u.first_name AS nominee_first, u.last_name AS nominee_last
         FROM election_nominations en
         JOIN users u ON u.id = en.nominee_id
         WHERE en.nominator_id = :uid AND en.position_id = :pid LIMIT 1'
    );
    $stmt->execute([':uid' => $userId, ':pid' => $positionId]);
    return $stmt->fetch() ?: null;
}

/** All nominations submitted by a user, keyed by position_id. */
function getUserNominationMap(int $userId): array
{
    $stmt = getDB()->prepare(
        'SELECT en.position_id, en.nominee_id, en.message,
                u.first_name AS nominee_first, u.last_name AS nominee_last
         FROM election_nominations en
         JOIN users u ON u.id = en.nominee_id
         WHERE en.nominator_id = :uid'
    );
    $stmt->execute([':uid' => $userId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['position_id']] = $row;
    }
    return $map;
}

/** Total nomination counts keyed by position_id (all positions). */
function getNominationCountMap(): array
{
    $rows = getDB()->query(
        'SELECT position_id, COUNT(*) AS cnt FROM election_nominations GROUP BY position_id'
    )->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[$row['position_id']] = (int)$row['cnt'];
    }
    return $map;
}

/** Nominees for a position ranked by number of nominations received. */
function getNominationResults(int $positionId): array
{
    $stmt = getDB()->prepare(
        'SELECT en.nominee_id, u.first_name, u.last_name,
                COUNT(*) AS nomination_count
         FROM election_nominations en
         JOIN users u ON u.id = en.nominee_id
         WHERE en.position_id = :pid
         GROUP BY en.nominee_id, u.first_name, u.last_name
         ORDER BY nomination_count DESC, u.first_name ASC'
    );
    $stmt->execute([':pid' => $positionId]);
    return $stmt->fetchAll();
}

/** Total nominations submitted for a position. */
function getTotalNominations(int $positionId): int
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM election_nominations WHERE position_id = :pid'
    );
    $stmt->execute([':pid' => $positionId]);
    return (int)$stmt->fetchColumn();
}

function sendElectionWinnerEmail(array $winner, string $positionTitle): bool
{
    if (!defined('PHPMAILER_AVAILABLE') || !PHPMAILER_AVAILABLE) {
        return false;
    }

    $siteName = getSetting('site_name', 'TUNEDIK Alumni');
    $name     = htmlspecialchars($winner['first_name'] . ' ' . $winner['last_name'], ENT_QUOTES);

    $subject = "🏆 Congratulations! You've won the election — {$positionTitle}";
    $body    = "
    <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto'>
      <div style='background:#1a237e;color:#fff;padding:2rem;text-align:center;border-radius:8px 8px 0 0'>
        <h1 style='margin:0;font-size:2rem'>🏆</h1>
        <h2 style='margin:.5rem 0 0'>Congratulations!</h2>
      </div>
      <div style='background:#f9f9f9;padding:2rem;border-radius:0 0 8px 8px'>
        <p>Dear <strong>{$name}</strong>,</p>
        <p>We are delighted to inform you that you have been <strong>elected</strong> as
           <strong>{$positionTitle}</strong> of the {$siteName}.</p>
        <p>Your fellow members have placed their trust in you. We congratulate you on this achievement
           and look forward to your leadership and contributions.</p>
        <p style='margin-top:2rem'>Warm regards,<br><strong>{$siteName} NEC</strong></p>
      </div>
    </div>";

    try {
        $mail = buildMailer();
        if (!$mail) return false;
        $mail->addAddress($winner['email'], $winner['first_name'] . ' ' . $winner['last_name']);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<p>'], ["\n", "\n"], $body));
        return $mail->send();
    } catch (Throwable $e) {
        error_log('Election winner email error: ' . $e->getMessage());
        return false;
    }
}
