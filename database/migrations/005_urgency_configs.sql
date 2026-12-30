-- 005_urgency_configs.sql
-- Configurable day thresholds for case urgency badges

CREATE TABLE IF NOT EXISTS urgency_configs (
    level          VARCHAR(16) PRIMARY KEY,
    days_threshold INTEGER NOT NULL,
    label          VARCHAR(64) NOT NULL,
    updated_at     TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_urgency_level CHECK (level IN ('red', 'orange', 'yellow', 'green'))
);

INSERT INTO urgency_configs (level, days_threshold, label) VALUES
    ('red', 0, 'Red · Overdue or contempt <= 10d'),
    ('orange', 3, 'Orange · Due within 3 days'),
    ('yellow', 10, 'Yellow · Due within 10 days'),
    ('green', 9999, 'Green · Later')
ON CONFLICT (level) DO NOTHING;
