-- 006_feedback.sql
-- Public feedback submissions with strict constraints

CREATE TABLE IF NOT EXISTS feedback (
    id           BIGSERIAL PRIMARY KEY,
    full_name    VARCHAR(120) NOT NULL,
    email        VARCHAR(160) NOT NULL,
    category     VARCHAR(32) NOT NULL DEFAULT 'general',
    rating       SMALLINT NOT NULL,
    message      TEXT NOT NULL,
    submitted_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_feedback_name CHECK (char_length(btrim(full_name)) >= 2),
    CONSTRAINT chk_feedback_category CHECK (category IN ('general', 'bug', 'suggestion', 'accessibility')),
    CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT chk_feedback_message CHECK (char_length(btrim(message)) BETWEEN 10 AND 1000)
);

CREATE INDEX IF NOT EXISTS idx_feedback_submitted_at ON feedback(submitted_at DESC);
