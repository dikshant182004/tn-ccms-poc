-- 004_pg_objects.sql
-- Functions, Triggers, Stored Procedures (with NOT FOUND rollback safety), View, Materialized View

CREATE OR REPLACE FUNCTION fn_touch_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_users_touch ON users;
CREATE TRIGGER trg_users_touch
BEFORE UPDATE ON users
FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();

DROP TRIGGER IF EXISTS trg_cases_touch ON cases;
CREATE TRIGGER trg_cases_touch
BEFORE UPDATE ON cases
FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();

CREATE OR REPLACE FUNCTION fn_audit_case_status()
RETURNS TRIGGER AS $$
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        INSERT INTO audit_log (user_id, action, target_type, target_id, details)
        VALUES (
            NEW.assigned_to,
            'case_status_changed',
            'cases',
            NEW.id,
            jsonb_build_object('from', OLD.status, 'to', NEW.status)
        );
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_cases_audit ON cases;
CREATE TRIGGER trg_cases_audit
AFTER UPDATE ON cases
FOR EACH ROW EXECUTE FUNCTION fn_audit_case_status();

CREATE OR REPLACE PROCEDURE sp_assign_case(p_case_id BIGINT, p_to_user BIGINT, p_by_user BIGINT)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE cases SET assigned_to = p_to_user, status = 'assigned', rejection_reason = NULL
    WHERE id = p_case_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Case % not found', p_case_id;
    END IF;

    UPDATE assignments SET is_current = FALSE WHERE case_id = p_case_id AND is_current = TRUE;
    INSERT INTO assignments (case_id, assigned_to, assigned_by, is_current)
    VALUES (p_case_id, p_to_user, p_by_user, TRUE);
END;
$$;

CREATE OR REPLACE PROCEDURE sp_approve_case(p_case_id BIGINT)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE cases SET status = 'approved' WHERE id = p_case_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Case % not found', p_case_id;
    END IF;
END;
$$;

CREATE OR REPLACE PROCEDURE sp_reject_case(p_case_id BIGINT, p_reason TEXT)
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE cases SET status = 'rejected', rejection_reason = p_reason WHERE id = p_case_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Case % not found', p_case_id;
    END IF;
END;
$$;

CREATE OR REPLACE VIEW v_urgent_cases AS
SELECT c.id, c.case_number, ct.name AS court_name, c.title, c.status, c.due_date, c.assigned_to
FROM cases c
JOIN courts ct ON ct.id = c.court_id
WHERE c.is_urgent = TRUE
   OR (c.due_date IS NOT NULL AND c.due_date <= CURRENT_DATE + INTERVAL '3 days');

DROP MATERIALIZED VIEW IF EXISTS mv_court_status_totals;
CREATE MATERIALIZED VIEW mv_court_status_totals AS
SELECT ct.code AS court_code, ct.name AS court_name, c.status, COUNT(*)::INT AS total
FROM cases c
JOIN courts ct ON ct.id = c.court_id
GROUP BY ct.code, ct.name, c.status;
