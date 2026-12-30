<?php
declare(strict_types=1);

final class DashboardController
{
    public static function overview(Request $req): void
    {
        Response::json(CaseService::overview(getPdo(), $req->user));
    }

    public static function cases(Request $req): void
    {
        Response::json(CaseService::listCases(getPdo(), $req->user, $req->query));
    }

    public static function exportCsv(Request $req): never
    {
        $res = CaseService::listCases(getPdo(), $req->user, array_merge($req->query, ['export' => true]));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ccms-cases.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Case Number', 'Court', 'Title', 'Status', 'Urgency', 'Due Date']);
        foreach ($res['data'] as $r) {
            fputcsv($out, [$r['case_number'], $r['court_name'], $r['title'], $r['status'], $r['urgency'], $r['due_date'] ?? '']);
        }
        fclose($out);
        exit;
    }

    public static function alerts(Request $req): void
    {
        $pdo = getPdo();
        $isAdmin = ($req->user['role'] ?? '') === 'admin';
        $sql = 'SELECT a.*, c.case_number, ct.name AS court_name, u.full_name AS recipient_name FROM alerts a JOIN cases c ON c.id = a.case_id JOIN courts ct ON ct.id = c.court_id LEFT JOIN users u ON u.id = a.recipient_user_id';
        $params = [];
        if (!$isAdmin) {
            $sql .= ' WHERE a.recipient_user_id = :uid';
            $params[':uid'] = (int) $req->user['sub'];
        }
        $sql .= ' ORDER BY a.sent_at DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        Response::json(['data' => $stmt->fetchAll()]);
    }

    public static function runAlerts(Request $req): void
    {
        $res = AlertService::run(getPdo(), (int) $req->user['sub']);
        Response::json(['message' => "Simulated {$res['created']} alert(s) from {$res['scanned']} case(s)."] + $res);
    }

    public static function missingItems(Request $req): void
    {
        Response::json(['data' => CaseService::missingItems(getPdo(), $req->user)]);
    }

    public static function analytics(Request $req): void
    {
        Response::json(CaseService::analytics(getPdo(), $req->user));
    }

    public static function registers(Request $req): void
    {
        Response::json(['data' => CaseService::registers(getPdo(), $req->user)]);
    }

    public static function returnCase(Request $req, array $params): void
    {
        $cid = (int) ($params['id'] ?? 0);
        $reason = trim((string) ($req->json['reason'] ?? ''));
        if (strlen($reason) < 5) {
            Response::error('Please provide a clear reason (at least 5 characters).', 422, 'REASON_REQUIRED');
        }
        $pdo = getPdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE cases SET status = 'returned', assigned_to = NULL, rejection_reason = :r WHERE id = :id AND assigned_to = :uid");
            $stmt->execute([':r' => $reason, ':id' => $cid, ':uid' => (int) $req->user['sub']]);
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                Response::error('Case not found or not assigned to you.', 404, 'NOT_FOUND');
            }
            $pdo->exec('REFRESH MATERIALIZED VIEW mv_court_status_totals');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        Response::json(['message' => 'Case returned to Admin.']);
    }

    public static function adminAction(Request $req, array $params): void
    {
        $cid = (int) ($params['id'] ?? 0);
        $action = (string) ($params['action'] ?? '');
        $pdo = getPdo();
        $pdo->beginTransaction();
        try {
            if ($action === 'approve') {
                $pdo->prepare('CALL sp_approve_case(:id)')->execute([':id' => $cid]);
            } elseif ($action === 'reject') {
                $reason = trim((string) ($req->json['reason'] ?? 'Rejected by Admin'));
                $pdo->prepare('CALL sp_reject_case(:id, :r)')->execute([':id' => $cid, ':r' => $reason]);
            } else {
                $pdo->rollBack();
                Response::error('Unsupported action.', 422, 'INVALID_ACTION');
            }
            $pdo->exec('REFRESH MATERIALIZED VIEW mv_court_status_totals');
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (str_contains($e->getMessage(), 'not found')) {
                Response::error('Case not found.', 404, 'NOT_FOUND');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        Response::json(['message' => "Case {$action}d."]);
    }
}
