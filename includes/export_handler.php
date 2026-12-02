<?php
/**
 * TUNEDIK — Shared Excel export handler.
 * Include this file from admin/export.php or financial/export.php
 * after setting up auth and requiring app.php.
 *
 * Expects: $db (PDO), report type from $_GET['type'], date params.
 */

require_once ROOT_PATH . '/includes/xlsx_writer.php';

$type     = $_GET['type']  ?? 'payments';
$fromDate = $_GET['from']  ?? date('Y-m-01');
$toDate   = $_GET['to']    ?? date('Y-m-d');
$status   = $_GET['status'] ?? '';

$xls = new XlsxWriter();
$now = date('d M Y H:i');

// ── Helper: safe string ───────────────────────────────────────
function xVal($v): string
{
    return $v !== null ? (string)$v : '';
}

// ═════════════════════════════════════════════════════════════
// REPORT TYPES
// ═════════════════════════════════════════════════════════════

// ── 1. Payments / Revenue report ─────────────────────────────
if ($type === 'payments') {
    $xls->setTitle('Payments Report');

    $xls->addHeading(['TUNEDIK — Payments Report']);
    $xls->addRow(['Period: ' . $fromDate . ' to ' . $toDate . '    Exported: ' . $now]);
    $xls->addBlank();

    // Summary
    $s = $db->prepare(
        'SELECT
           COUNT(*) AS total,
           COALESCE(SUM(CASE WHEN status="success" THEN amount ELSE 0 END),0) AS revenue,
           COALESCE(SUM(CASE WHEN status="success" AND method="paystack" THEN amount ELSE 0 END),0) AS online,
           COALESCE(SUM(CASE WHEN status="success" AND (method="offline" OR method="bank_transfer" OR method="cash" OR method="cheque" OR method="manual") THEN amount ELSE 0 END),0) AS offline,
           COUNT(CASE WHEN status="pending" THEN 1 END) AS pending,
           COUNT(CASE WHEN status="rejected" THEN 1 END) AS rejected
         FROM payments
         WHERE DATE(created_at) BETWEEN :f AND :t'
    );
    $s->execute([':f' => $fromDate, ':t' => $toDate]);
    $sum = $s->fetch();

    $xls->addHeading(['Summary']);
    $xls->addRow(['Total Transactions',  xVal($sum['total'])]);
    $xls->addRow(['Total Revenue (₦)',   number_format((float)$sum['revenue'], 2)]);
    $xls->addRow(['Online (Paystack)',    number_format((float)$sum['online'],  2)]);
    $xls->addRow(['Offline / Manual',    number_format((float)$sum['offline'], 2)]);
    $xls->addRow(['Pending',             xVal($sum['pending'])]);
    $xls->addRow(['Rejected',            xVal($sum['rejected'])]);
    $xls->addBlank();

    // Detail
    $where  = ['DATE(p.created_at) BETWEEN :f AND :t'];
    $params = [':f' => $fromDate, ':t' => $toDate];
    if ($status && in_array($status, ['pending','success','rejected','failed'], true)) {
        $where[]          = 'p.status = :st';
        $params[':st']    = $status;
    }

    $rows = $db->prepare(
        'SELECT p.id, p.reference, p.amount, p.method, p.status,
                p.notes, p.created_at, p.approved_at,
                u.first_name, u.last_name, u.email, u.phone, u.state, u.country,
                m.membership_id,
                a.first_name AS appr_first, a.last_name AS appr_last
         FROM payments p
         JOIN users u ON u.id = p.user_id
         LEFT JOIN memberships m ON m.user_id = p.user_id
         LEFT JOIN users a ON a.id = p.approved_by
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY p.created_at DESC'
    );
    $rows->execute($params);
    $payments = $rows->fetchAll();

    $xls->addHeading(['Transaction Details']);
    $xls->addHeading([
        '#', 'Reference', 'Member Name', 'Email', 'Phone',
        'State', 'Membership ID', 'Amount (₦)', 'Method',
        'Status', 'Notes', 'Approved By', 'Approved At', 'Date'
    ]);

    $i = 1;
    foreach ($payments as $p) {
        $approver = trim(xVal($p['appr_first']) . ' ' . xVal($p['appr_last']));
        $xls->addRow([
            $i++,
            xVal($p['reference']),
            trim($p['first_name'] . ' ' . $p['last_name']),
            xVal($p['email']),
            xVal($p['phone']),
            xVal($p['state']),
            xVal($p['membership_id']),
            number_format((float)$p['amount'], 2),
            xVal($p['method']),
            xVal($p['status']),
            xVal($p['notes']),
            $approver ?: '—',
            $p['approved_at'] ? date('d M Y H:i', strtotime($p['approved_at'])) : '—',
            date('d M Y H:i', strtotime($p['created_at'])),
        ]);
    }

    $xls->download('payments_' . $fromDate . '_to_' . $toDate . '.xlsx');
}

// ── 2. Members report ─────────────────────────────────────────
if ($type === 'members') {
    $xls->setTitle('Members Report');

    $xls->addHeading(['TUNEDIK — Members Report']);
    $xls->addRow(['Exported: ' . $now]);
    $xls->addBlank();

    $memStatus = $_GET['mem_status'] ?? '';
    $where  = ["u.role = 'member'"];
    $params = [];
    if ($memStatus && in_array($memStatus, ['active','expired','pending'], true)) {
        $where[]          = 'm.status = :ms';
        $params[':ms']    = $memStatus;
    }

    $rows = $db->prepare(
        'SELECT u.id, u.first_name, u.last_name, u.email, u.phone,
                u.state, u.country, u.department, u.graduation_year,
                u.created_at AS registered_at,
                m.membership_id, m.status AS mem_status,
                m.membership_start_date, m.membership_expiry_date,
                (SELECT COUNT(*) FROM payments WHERE user_id=u.id AND status="success") AS paid_count,
                (SELECT SUM(amount) FROM payments WHERE user_id=u.id AND status="success") AS total_paid
         FROM users u
         LEFT JOIN memberships m ON m.user_id = u.id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY u.first_name, u.last_name'
    );
    $rows->execute($params);
    $members = $rows->fetchAll();

    $xls->addHeading([
        '#', 'First Name', 'Last Name', 'Email', 'Phone',
        'State', 'Country', 'Department', 'Graduation Year',
        'Membership ID', 'Status',
        'Start Date', 'Expiry Date',
        'Payments Made', 'Total Paid (₦)',
        'Registered On'
    ]);

    $i = 1;
    foreach ($members as $m) {
        $xls->addRow([
            $i++,
            xVal($m['first_name']),
            xVal($m['last_name']),
            xVal($m['email']),
            xVal($m['phone']),
            xVal($m['state']),
            xVal($m['country']),
            xVal($m['department']),
            xVal($m['graduation_year']),
            xVal($m['membership_id']),
            xVal($m['mem_status']) ?: 'Not activated',
            $m['membership_start_date']  ? date('d M Y', strtotime($m['membership_start_date']))  : '—',
            $m['membership_expiry_date'] ? date('d M Y', strtotime($m['membership_expiry_date'])) : '—',
            (int)$m['paid_count'],
            number_format((float)$m['total_paid'], 2),
            date('d M Y', strtotime($m['registered_at'])),
        ]);
    }

    $xls->download('members_report_' . date('Y-m-d') . '.xlsx');
}

// ── 3. Donations report ───────────────────────────────────────
if ($type === 'donations') {
    $xls->setTitle('Donations Report');

    $xls->addHeading(['TUNEDIK — Donations Report']);
    $xls->addRow(['Period: ' . $fromDate . ' to ' . $toDate . '    Exported: ' . $now]);
    $xls->addBlank();

    // Campaign summary
    $camps = $db->query(
        'SELECT dc.title, dc.status, dc.target_amount, dc.deadline,
                COALESCE(ds.raised,0) AS raised,
                COALESCE(ds.donors,0) AS donors
         FROM donation_campaigns dc
         LEFT JOIN (
             SELECT campaign_id, SUM(amount) AS raised, COUNT(*) AS donors
             FROM donation_payments WHERE status="success"
             GROUP BY campaign_id
         ) ds ON ds.campaign_id = dc.id
         ORDER BY dc.created_at DESC'
    )->fetchAll();

    $xls->addHeading(['Campaign Summary']);
    $xls->addHeading(['Campaign Title', 'Status', 'Target (₦)', 'Raised (₦)', 'Donors', 'Deadline']);
    foreach ($camps as $c) {
        $xls->addRow([
            xVal($c['title']),
            xVal($c['status']),
            number_format((float)$c['target_amount'], 2),
            number_format((float)$c['raised'], 2),
            (int)$c['donors'],
            $c['deadline'] ? date('d M Y', strtotime($c['deadline'])) : 'No deadline',
        ]);
    }
    $xls->addBlank();

    // Individual donations
    $dons = $db->prepare(
        'SELECT dp.donor_name, dp.donor_email, dp.amount, dp.method,
                dp.status, dp.message, dp.is_anonymous, dp.created_at,
                dc.title AS campaign_title,
                bu.first_name AS benef_first, bu.last_name AS benef_last,
                dc.beneficiary_name
         FROM donation_payments dp
         JOIN donation_campaigns dc ON dc.id = dp.campaign_id
         LEFT JOIN users bu ON bu.id = dc.beneficiary_user_id
         WHERE DATE(dp.created_at) BETWEEN :f AND :t
           AND dp.status = "success"
         ORDER BY dp.created_at DESC'
    );
    $dons->execute([':f' => $fromDate, ':t' => $toDate]);
    $donRows = $dons->fetchAll();

    $xls->addHeading(['Individual Donations']);
    $xls->addHeading([
        '#', 'Campaign', 'Beneficiary', 'Donor Name', 'Donor Email',
        'Amount (₦)', 'Method', 'Anonymous', 'Message', 'Date'
    ]);

    $i = 1;
    foreach ($donRows as $d) {
        $benef = $d['benef_first'] ? trim($d['benef_first'] . ' ' . $d['benef_last']) : xVal($d['beneficiary_name']);
        $xls->addRow([
            $i++,
            xVal($d['campaign_title']),
            $benef ?: 'General',
            $d['is_anonymous'] ? 'Anonymous' : xVal($d['donor_name']),
            $d['is_anonymous'] ? '—' : xVal($d['donor_email']),
            number_format((float)$d['amount'], 2),
            xVal($d['method']),
            $d['is_anonymous'] ? 'Yes' : 'No',
            xVal($d['message']),
            date('d M Y', strtotime($d['created_at'])),
        ]);
    }

    $xls->download('donations_' . $fromDate . '_to_' . $toDate . '.xlsx');
}

// ── 4. Expiring memberships ───────────────────────────────────
if ($type === 'expiring') {
    $xls->setTitle('Expiring Memberships');

    $days = max(1, (int)($_GET['days'] ?? 30));

    $xls->addHeading(['TUNEDIK — Expiring Memberships']);
    $xls->addRow(['Members expiring within ' . $days . ' days    Exported: ' . $now]);
    $xls->addBlank();

    $rows = $db->prepare(
        'SELECT u.first_name, u.last_name, u.email, u.phone, u.state,
                m.membership_id, m.membership_expiry_date,
                DATEDIFF(m.membership_expiry_date, CURDATE()) AS days_left
         FROM memberships m
         JOIN users u ON u.id = m.user_id
         WHERE m.status = "active"
           AND m.membership_expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :d DAY)
         ORDER BY m.membership_expiry_date ASC'
    );
    $rows->execute([':d' => $days]);
    $expiring = $rows->fetchAll();

    $xls->addHeading([
        '#', 'Name', 'Email', 'Phone', 'State',
        'Membership ID', 'Expiry Date', 'Days Left'
    ]);

    $i = 1;
    foreach ($expiring as $m) {
        $xls->addRow([
            $i++,
            trim($m['first_name'] . ' ' . $m['last_name']),
            xVal($m['email']),
            xVal($m['phone']),
            xVal($m['state']),
            xVal($m['membership_id']),
            date('d M Y', strtotime($m['membership_expiry_date'])),
            (int)$m['days_left'],
        ]);
    }

    $xls->download('expiring_memberships_' . date('Y-m-d') . '.xlsx');
}

// ── 5. Elections report ───────────────────────────────────────
if ($type === 'elections') {
    require_once ROOT_PATH . '/includes/election_functions.php';

    $xls->setTitle('Election Results');
    $xls->addHeading(['TUNEDIK — Election Results Report']);
    $xls->addRow(["Generated: {$now}"]);
    $xls->addBlank();

    $positions = getAllPositions();

    foreach ($positions as $pos) {
        $state   = electionState($pos);
        $results = getPositionResults((int)$pos['id']);
        $total   = array_sum(array_column($results, 'vote_count'));

        $xls->addHeading([
            'Position: ' . $pos['title'],
            '', '', '', '', '', ''
        ]);
        $xls->addRow(['State: ' . $state, '', '', '', '', '', '']);
        $xls->addRow([
            'Application Period:',
            date('d M Y', strtotime($pos['application_start'])) . ' – ' . date('d M Y', strtotime($pos['application_end'])),
            '', '', '', '', ''
        ]);
        $xls->addRow([
            'Voting Period:',
            date('d M Y', strtotime($pos['voting_start'])) . ' – ' . date('d M Y', strtotime($pos['voting_end'])),
            '', '', '', '', ''
        ]);
        $xls->addRow(['Total Votes: ' . $total, '', '', '', '', '', '']);
        $xls->addBlank();

        if (!empty($results)) {
            $xls->addHeading(['#', 'Candidate', 'Membership ID', 'State', 'Votes', 'Share (%)', 'Winner']);
            foreach ($results as $idx => $r) {
                $pct      = $total > 0 ? round($r['vote_count'] / $total * 100, 1) : 0;
                $isWinner = ($idx === 0 && $state === 'ended' && (int)$r['vote_count'] > 0);
                $xls->addRow([
                    $idx + 1,
                    trim($r['first_name'] . ' ' . $r['last_name']),
                    xVal($r['membership_id']),
                    xVal($r['state']),
                    (int)$r['vote_count'],
                    $pct,
                    $isWinner ? 'YES' : '',
                ]);
            }
        } else {
            $xls->addRow(['No approved candidates.', '', '', '', '', '', '']);
        }

        $xls->addBlank();
        $xls->addBlank();
    }

    $xls->download('election_results_' . date('Y-m-d') . '.xlsx');
}

// Fallback
http_response_code(400);
echo 'Unknown report type.';
exit;
