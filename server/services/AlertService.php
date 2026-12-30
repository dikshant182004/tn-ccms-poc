<?php
declare(strict_types=1);

final class AlertService
{
    /**
     * Generates simulated reminders, escalations, contempt and appeal warnings.
     * Duplicate-safe via UNIQUE (case_id, alert_type, sent_date). Sends nothing real.
     */
    public static function run(PDO $pdo, ?int $fallbackUserId = null): array
    {
        $sql = <<<'SQL'
            SELECT c.id, c.assigned_to, c.due_date, c.status,
                   ct.due_date AS contempt_due, ct.status AS contempt_status,
                   ap.filing_limit AS appeal_limit
            FROM cases c
            LEFT JOIN contempt ct ON ct.case_id = c.id AND ct.status IN ('notice_issued', 'pending')
            LEFT JOIN appeals ap ON ap.case_id = c.id AND ap.status = 'proposed'
            WHERE c.status NOT IN ('complied', 'rejected')
        SQL;
        $rows = $pdo->query($sql)->fetchAll();

        $ins = $pdo->prepare(<<<'SQL'
            INSERT INTO alerts (case_id, recipient_user_id, alert_type, channel, status, sent_date)
            VALUES (:cid, :uid, :type, 'simulated_cron', 'logged', CURRENT_DATE)
            ON CONFLICT (case_id, alert_type, sent_date) DO NOTHING
        SQL);

        $created = 0;
        $today = new DateTimeImmutable('today');

        foreach ($rows as $r) {
            $types = [];
            if (!empty($r['contempt_due']) && new DateTimeImmutable($r['contempt_due']) <= $today->modify('+10 days')) {
                $types[] = 'contempt_warning';
            }
            if (!empty($r['appeal_limit']) && new DateTimeImmutable($r['appeal_limit']) <= $today->modify('+10 days')) {
                $types[] = 'appeal_limit';
            }
            if (!empty($r['due_date'])) {
                $due = new DateTimeImmutable($r['due_date']);
                if ($due < $today) {
                    $types[] = 'escalation';
                } elseif ($due <= $today->modify('+3 days')) {
                    $types[] = 'deadline_reminder';
                }
            }

            $recipient = $r['assigned_to'] ? (int) $r['assigned_to'] : $fallbackUserId;
            foreach ($types as $type) {
                $ins->execute([':cid' => (int) $r['id'], ':uid' => $recipient, ':type' => $type]);
                $created += $ins->rowCount();
            }
        }

        return ['created' => $created, 'scanned' => count($rows)];
    }
}
