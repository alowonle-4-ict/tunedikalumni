<?php
/**
 * TUNEDIK — Committee Management Helper Functions
 */

// ═══════════════════════════════════════════════════════════════
// STATUS META
// ═══════════════════════════════════════════════════════════════

function committeeStatusMeta(string $status): array
{
    return [
        'active'    => ['label' => 'Active',    'badge' => 'success', 'icon' => 'bi-check-circle-fill'],
        'completed' => ['label' => 'Completed', 'badge' => 'info',    'icon' => 'bi-flag-fill'],
        'dissolved' => ['label' => 'Dissolved', 'badge' => 'danger',  'icon' => 'bi-x-circle-fill'],
    ][$status] ?? ['label' => ucfirst($status), 'badge' => 'secondary', 'icon' => 'bi-circle'];
}

// ═══════════════════════════════════════════════════════════════
// DURATION
// ═══════════════════════════════════════════════════════════════

/**
 * Human-readable duration between two dates.
 * If $endDate is null, uses today.
 */
function committeeDuration(string $startDate, ?string $endDate = null): string
{
    $start = new DateTime($startDate);
    $end   = $endDate ? new DateTime($endDate) : new DateTime('today');
    $diff  = $start->diff($end);

    if ($diff->y > 0) {
        $str = $diff->y . ' yr' . ($diff->y > 1 ? 's' : '');
        if ($diff->m > 0) $str .= ', ' . $diff->m . ' mo';
    } elseif ($diff->m > 0) {
        $str = $diff->m . ' mo' . ($diff->m > 1 ? 's' : '');
        if ($diff->d > 0) $str .= ', ' . $diff->d . ' day' . ($diff->d > 1 ? 's' : '');
    } else {
        $str = $diff->days . ' day' . ($diff->days !== 1 ? 's' : '');
    }

    return $str;
}

// ═══════════════════════════════════════════════════════════════
// DATA FETCHERS
// ═══════════════════════════════════════════════════════════════

function getAllCommittees(string $status = ''): array
{
    $db  = getDB();
    $sql = '
        SELECT c.*,
               u.first_name AS creator_first, u.last_name AS creator_last,
               (SELECT COUNT(*) FROM committee_members WHERE committee_id = c.id) AS member_count,
               (SELECT CONCAT(u2.first_name," ",u2.last_name)
                FROM committee_members cm2
                JOIN users u2 ON u2.id = cm2.user_id
                WHERE cm2.committee_id = c.id AND cm2.role = "chair"
                LIMIT 1) AS chair_name
        FROM committees c
        JOIN users u ON u.id = c.created_by';

    if ($status) {
        $stmt = $db->prepare($sql . ' WHERE c.status = :s ORDER BY c.start_date DESC');
        $stmt->execute([':s' => $status]);
    } else {
        $stmt = $db->query($sql . ' ORDER BY c.start_date DESC');
    }
    return $stmt->fetchAll();
}

function getCommitteeById(int $id): ?array
{
    $stmt = getDB()->prepare('
        SELECT c.*,
               u.first_name AS creator_first, u.last_name AS creator_last,
               (SELECT COUNT(*) FROM committee_members WHERE committee_id = c.id) AS member_count
        FROM committees c
        JOIN users u ON u.id = c.created_by
        WHERE c.id = :id LIMIT 1
    ');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function getCommitteeMembers(int $committeeId): array
{
    $stmt = getDB()->prepare('
        SELECT cm.*, cm.role AS committee_role, cm.joined_at,
               u.first_name, u.last_name, u.email, u.phone,
               u.department, u.graduation_year, u.state,
               m.membership_id
        FROM committee_members cm
        JOIN users u ON u.id = cm.user_id
        LEFT JOIN memberships m ON m.user_id = cm.user_id
        WHERE cm.committee_id = :cid
        ORDER BY cm.role ASC, u.first_name ASC
    ');
    $stmt->execute([':cid' => $committeeId]);
    return $stmt->fetchAll();
}

function getUserCommittees(int $userId): array
{
    $stmt = getDB()->prepare('
        SELECT cm.role AS committee_role, cm.joined_at,
               c.id, c.name, c.purpose, c.start_date, c.end_date, c.status
        FROM committee_members cm
        JOIN committees c ON c.id = cm.committee_id
        WHERE cm.user_id = :uid
        ORDER BY c.start_date DESC
    ');
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetchAll();
}

function isCommitteeChair(int $userId, int $committeeId): bool
{
    $stmt = getDB()->prepare('
        SELECT COUNT(*) FROM committee_members
        WHERE user_id = :uid AND committee_id = :cid AND role = "chair"
    ');
    $stmt->execute([':uid' => $userId, ':cid' => $committeeId]);
    return (int)$stmt->fetchColumn() > 0;
}

function getActiveMembers(): array
{
    return getDB()->query('
        SELECT u.id, u.first_name, u.last_name, u.email, m.membership_id
        FROM users u
        JOIN memberships m ON m.user_id = u.id
        WHERE u.role = "member" AND m.status = "active"
        ORDER BY u.first_name, u.last_name
    ')->fetchAll();
}

/** Returns all registered (is_active=1) members regardless of payment status. */
function getAllRegisteredMembers(): array
{
    return getDB()->query('
        SELECT u.id, u.first_name, u.last_name, u.email,
               (SELECT membership_id FROM memberships WHERE user_id = u.id AND status = "active" LIMIT 1) AS membership_id,
               (SELECT COUNT(*) FROM memberships WHERE user_id = u.id AND status = "active") > 0 AS has_paid
        FROM users u
        WHERE u.role = "member" AND u.is_active = 1
        ORDER BY u.first_name, u.last_name
    ')->fetchAll();
}

// ═══════════════════════════════════════════════════════════════
// COMMITTEE REPORTS
// ═══════════════════════════════════════════════════════════════

function getCommitteeReports(int $committeeId): array
{
    $stmt = getDB()->prepare('
        SELECT cr.*,
               u.first_name, u.last_name
        FROM committee_reports cr
        JOIN users u ON u.id = cr.uploaded_by
        WHERE cr.committee_id = :cid
        ORDER BY cr.uploaded_at DESC
    ');
    $stmt->execute([':cid' => $committeeId]);
    return $stmt->fetchAll();
}

function addCommitteeReport(int $committeeId, int $uploadedBy, string $title, string $filename, string $originalName): void
{
    getDB()->prepare('
        INSERT INTO committee_reports (committee_id, uploaded_by, title, filename, original_name)
        VALUES (:cid, :uid, :title, :fn, :on)
    ')->execute([
        ':cid'   => $committeeId,
        ':uid'   => $uploadedBy,
        ':title' => $title,
        ':fn'    => $filename,
        ':on'    => $originalName,
    ]);
}

function deleteCommitteeReport(int $reportId, int $committeeId): ?string
{
    $stmt = getDB()->prepare('
        SELECT filename FROM committee_reports WHERE id = :id AND committee_id = :cid LIMIT 1
    ');
    $stmt->execute([':id' => $reportId, ':cid' => $committeeId]);
    $row = $stmt->fetch();
    if (!$row) return null;

    getDB()->prepare('DELETE FROM committee_reports WHERE id = :id')
           ->execute([':id' => $reportId]);

    return $row['filename'];
}

function isCommitteeMember(int $userId, int $committeeId): bool
{
    $stmt = getDB()->prepare('
        SELECT COUNT(*) FROM committee_members
        WHERE user_id = :uid AND committee_id = :cid
    ');
    $stmt->execute([':uid' => $userId, ':cid' => $committeeId]);
    return (int)$stmt->fetchColumn() > 0;
}
