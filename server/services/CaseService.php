<?php
declare(strict_types=1);

final class CaseService
{
    public static function urgencyConfig(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT level, days_threshold FROM urgency_configs')->fetchAll();
        $map = ['red' => 0, 'orange' => 3, 'yellow' => 10, 'green' => 9999];
        foreach ($rows as $r) {
            $map[$r['level']] = (int) $r['days_threshold'];
        }
        return $map;
    }

    public static function computeUrgency(array $c, array $cfg): string
    {
        if (in_array($c['status'] ?? '', ['complied', 'rejected'], true)) {
            return 'green';
        }
        $today = new DateTimeImmutable('today');
        if (!empty($c['contempt_due']) && in_array($c['contempt_status'] ?? '', ['notice_issued', 'pending'], true)) {
            if (new DateTimeImmutable($c['contempt_due']) <= $today->modify('+10 days')) {
                return 'red';
            }
        }
        if (!empty($c['due_date'])) {
            $due = new DateTimeImmutable($c['due_date']);
            if ($due < $today) {
                return 'red';
            }
            $diff = (int) $today->diff($due)->format('%r%a');
            if ($diff <= $cfg['orange']) {
                return 'orange';
            }
            if ($diff <= $cfg['yellow']) {
                return 'yellow';
            }
        }
        return 'green';
    }

    private static function scopedRows(PDO $pdo, array $user): array
    {
        $isAdmin = ($user['role'] ?? '') === 'admin';
        $params = [];
        $where = $isAdmin ? '' : 'WHERE c.assigned_to = :uid';
        if (!$isAdmin) {
            $params[':uid'] = (int) $user['sub'];
        }

        $sql = <<<SQL
            SELECT c.*, ct.code AS court_code, ct.name AS court_name, s.name AS section_name,
                   u.full_name AS assigned_name,
                   ca.status AS affidavit_status,
                   h.next_hearing_date,
                   o.order_status, o.order_copy_uploaded,
                   co.status AS contempt_status, co.due_date AS contempt_due,
                   ap.appeal_type, ap.status AS appeal_status,
                   op.status AS opinion_status
            FROM cases c
            JOIN courts ct ON ct.id = c.court_id
            LEFT JOIN sections s ON s.id = c.section_id
            LEFT JOIN users u ON u.id = c.assigned_to
            LEFT JOIN LATERAL (SELECT status FROM counter_affidavits WHERE case_id = c.id ORDER BY id DESC LIMIT 1) ca ON TRUE
            LEFT JOIN LATERAL (SELECT MIN(hearing_date) AS next_hearing_date FROM hearings WHERE case_id = c.id) h ON TRUE
            LEFT JOIN LATERAL (SELECT order_status, order_copy_uploaded FROM orders WHERE case_id = c.id ORDER BY id DESC LIMIT 1) o ON TRUE
            LEFT JOIN LATERAL (SELECT status, due_date FROM contempt WHERE case_id = c.id ORDER BY id DESC LIMIT 1) co ON TRUE
            LEFT JOIN LATERAL (SELECT appeal_type, status FROM appeals WHERE case_id = c.id ORDER BY id DESC LIMIT 1) ap ON TRUE
            LEFT JOIN LATERAL (SELECT status FROM opinions WHERE case_id = c.id ORDER BY id DESC LIMIT 1) op ON TRUE
            {$where}
            ORDER BY c.updated_at DESC
        SQL;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function overview(PDO $pdo, array $user): array
    {
        $cfg = self::urgencyConfig($pdo);
        $rows = self::scopedRows($pdo, $user);
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');

        $urgency = ['red' => 0, 'orange' => 0, 'yellow' => 0, 'green' => 0];
        $totals = ['all' => 0, 'madras' => 0, 'madurai' => 0, 'supreme' => 0];
        $daily = ['received_today' => 0, 'completed_today' => 0];
        $actFirst = [];

        foreach ($rows as $r) {
            $totals['all']++;
            if ($r['court_code'] === 'MHC') $totals['madras']++;
            if ($r['court_code'] === 'MB') $totals['madurai']++;
            if ($r['court_code'] === 'SC') $totals['supreme']++;
            if (($r['received_date'] ?? '') === $today) $daily['received_today']++;
            if (($r['completed_date'] ?? '') === $today) $daily['completed_today']++;

            $lvl = self::computeUrgency($r, $cfg);
            $urgency[$lvl]++;
            if (in_array($lvl, ['red', 'orange'], true)) {
                $r['urgency'] = $lvl;
                $actFirst[] = $r;
            }
        }

        return [
            'totals' => $totals,
            'urgency' => $urgency,
            'daily_tracker' => $daily,
            'act_first' => array_slice($actFirst, 0, 8),
        ];
    }

    public static function listCases(PDO $pdo, array $user, array $opts): array
    {
        $cfg = self::urgencyConfig($pdo);
        $rows = self::scopedRows($pdo, $user);
        $search = strtolower(trim((string) ($opts['search'] ?? '')));
        $court = (string) ($opts['court'] ?? '');
        $urgencyFilter = (string) ($opts['urgency'] ?? '');

        $filtered = [];
        foreach ($rows as $r) {
            $r['urgency'] = self::computeUrgency($r, $cfg);
            if ($court !== '' && $r['court_name'] !== $court) continue;
            if ($urgencyFilter !== '' && $r['urgency'] !== $urgencyFilter) continue;
            if ($search !== '') {
                $hay = strtolower($r['case_number'] . ' ' . $r['title'] . ' ' . $r['court_name']);
                if (!str_contains($hay, $search)) continue;
            }
            $filtered[] = $r;
        }

        $sortBy = in_array($opts['sort_by'] ?? '', ['case_number', 'court_name', 'status', 'due_date'], true) ? $opts['sort_by'] : 'due_date';
        $dir = ($opts['sort_dir'] ?? 'asc') === 'desc' ? -1 : 1;
        usort($filtered, fn($a, $b) => $dir * strcmp((string) ($a[$sortBy] ?? ''), (string) ($b[$sortBy] ?? '')));

        $total = count($filtered);
        $page = max(1, (int) ($opts['page'] ?? 1));
        $limit = min(100, max(1, (int) ($opts['limit'] ?? 10)));
        $slice = !empty($opts['export']) ? $filtered : array_slice($filtered, ($page - 1) * $limit, $limit);

        return ['data' => $slice, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    public static function missingItems(PDO $pdo, array $user): array
    {
        $rows = self::scopedRows($pdo, $user);
        $items = [];
        $seen = [];

        foreach ($rows as $r) {
            $seen[$r['case_number']] = ($seen[$r['case_number']] ?? 0) + 1;
        }
        foreach ($rows as $r) {
            $missing = [];
            if (empty($r['section_id'])) $missing[] = 'Department / Section';
            if (empty($r['next_hearing_date'])) $missing[] = 'Hearing Date';
            if (($r['affidavit_status'] ?? 'not_filed') === 'not_filed') $missing[] = 'Counter Affidavit';
            if (empty($r['order_copy_uploaded'])) $missing[] = 'Order Copy';
            if (empty($r['assigned_to'])) $missing[] = 'Assignee';
            if (($seen[$r['case_number']] ?? 0) > 1) $missing[] = 'Duplicate Case Number';

            if ($missing) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'case_number' => $r['case_number'],
                    'court_name' => $r['court_name'],
                    'missing' => $missing,
                ];
            }
        }
        return $items;
    }

    public static function analytics(PDO $pdo, array $user): array
    {
        $cfg = self::urgencyConfig($pdo);
        $rows = self::scopedRows($pdo, $user);
        $today = new DateTimeImmutable('today');

        $urgency = ['red' => 0, 'orange' => 0, 'yellow' => 0, 'green' => 0];
        $ageing = ['0-7d' => 0, '8-30d' => 0, '30d+' => 0];
        $workload = [];
        $rejections = [];
        $heatmap = [];
        $trends = ['received' => [], 'completed' => []];

        foreach ($rows as $r) {
            $urgency[self::computeUrgency($r, $cfg)]++;
            $sec = $r['section_name'] ?: 'Unassigned';
            $workload[$sec] = ($workload[$sec] ?? 0) + 1;

            if (!empty($r['received_date'])) {
                $d = $r['received_date'];
                $heatmap[$d] = ($heatmap[$d] ?? 0) + 1;
                $trends['received'][$d] = ($trends['received'][$d] ?? 0) + 1;
                if (!in_array($r['status'], ['complied', 'rejected'], true)) {
                    $days = (int) (new DateTimeImmutable($d))->diff($today)->format('%a');
                    if ($days <= 7) $ageing['0-7d']++;
                    elseif ($days <= 30) $ageing['8-30d']++;
                    else $ageing['30d+']++;
                }
            }
            if (!empty($r['completed_date'])) {
                $cd = $r['completed_date'];
                $trends['completed'][$cd] = ($trends['completed'][$cd] ?? 0) + 1;
            }
            if ($r['status'] === 'rejected' && !empty($r['rejection_reason'])) {
                $rr = $r['rejection_reason'];
                $rejections[$rr] = ($rejections[$rr] ?? 0) + 1;
            }
        }

        return [
            'urgency_split' => $urgency,
            'ageing' => $ageing,
            'section_workload' => $workload,
            'rejection_reasons' => $rejections,
            'heatmap' => $heatmap,
            'trends' => $trends,
            'funnel' => [
                'Received' => count($rows),
                'Assigned' => count(array_filter($rows, fn($r) => !empty($r['assigned_to']))),
                'Affidavit Filed' => count(array_filter($rows, fn($r) => ($r['affidavit_status'] ?? '') === 'filed')),
                'Complied' => count(array_filter($rows, fn($r) => $r['status'] === 'complied')),
            ],
        ];
    }

    public static function registers(PDO $pdo, array $user): array
    {
        $rows = self::scopedRows($pdo, $user);
        $fees = $pdo->query('SELECT status, COUNT(*)::INT AS cnt FROM fee_bills GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

        return [
            ['name' => 'Case Receipt (AG vs Direct)', 'AG' => count(array_filter($rows, fn($r) => $r['received_via'] === 'AG')), 'Direct' => count(array_filter($rows, fn($r) => $r['received_via'] === 'direct'))],
            ['name' => 'Civil vs Criminal', 'Civil' => count(array_filter($rows, fn($r) => $r['case_type'] === 'civil')), 'Criminal' => count(array_filter($rows, fn($r) => $r['case_type'] === 'criminal'))],
            ['name' => 'Supreme Court', 'Total' => count(array_filter($rows, fn($r) => $r['court_code'] === 'SC'))],
            ['name' => 'Allocation', 'Assigned' => count(array_filter($rows, fn($r) => !empty($r['assigned_to']))), 'Unassigned' => count(array_filter($rows, fn($r) => empty($r['assigned_to'])))],
            ['name' => 'Pending vs Disposed', 'Pending' => count(array_filter($rows, fn($r) => !in_array($r['status'], ['complied', 'rejected'], true))), 'Disposed' => count(array_filter($rows, fn($r) => in_array($r['status'], ['complied', 'rejected'], true)))],
            ['name' => 'Cause List', 'Scheduled' => count(array_filter($rows, fn($r) => !empty($r['next_hearing_date'])))],
            ['name' => 'Vetting', 'Vetted' => count(array_filter($rows, fn($r) => ($r['affidavit_status'] ?? '') === 'vetted')), 'Pending' => count(array_filter($rows, fn($r) => ($r['affidavit_status'] ?? '') === 'draft'))],
            ['name' => 'Counter Affidavits', 'Filed' => count(array_filter($rows, fn($r) => ($r['affidavit_status'] ?? '') === 'filed')), 'Not Filed' => count(array_filter($rows, fn($r) => ($r['affidavit_status'] ?? 'not_filed') === 'not_filed'))],
            ['name' => 'Contempt', 'Active' => count(array_filter($rows, fn($r) => in_array($r['contempt_status'] ?? '', ['notice_issued', 'pending'], true))), 'Closed' => count(array_filter($rows, fn($r) => ($r['contempt_status'] ?? '') === 'closed'))],
            ['name' => 'Orders', 'Complied' => count(array_filter($rows, fn($r) => ($r['order_status'] ?? '') === 'complied')), 'Awaited' => count(array_filter($rows, fn($r) => ($r['order_status'] ?? 'awaited') === 'awaited'))],
            ['name' => 'Opinion', 'Received' => count(array_filter($rows, fn($r) => ($r['opinion_status'] ?? '') === 'received')), 'Sought' => count(array_filter($rows, fn($r) => ($r['opinion_status'] ?? '') === 'sought'))],
            ['name' => 'Appeals / Review / SLP', 'Total' => count(array_filter($rows, fn($r) => !empty($r['appeal_type'])))],
            ['name' => 'Time Limits', 'With Due Date' => count(array_filter($rows, fn($r) => !empty($r['due_date'])))],
            ['name' => 'Write-ups', 'In Progress' => count(array_filter($rows, fn($r) => $r['status'] === 'assigned'))],
            ['name' => 'Fees', 'Approved' => (int) ($fees['approved'] ?? 0), 'Pending' => (int) ($fees['pending'] ?? 0)],
        ];
    }
}
