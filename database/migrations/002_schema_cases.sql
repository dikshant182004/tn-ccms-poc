-- 002_schema_cases.sql
-- Core case monitoring lifecycle tables

CREATE TABLE IF NOT EXISTS cases (
    id               BIGSERIAL PRIMARY KEY,
    case_number      VARCHAR(64) NOT NULL UNIQUE,
    court_id         BIGINT NOT NULL REFERENCES courts(id),
    section_id       BIGINT REFERENCES sections(id) ON DELETE SET NULL,
    assigned_to      BIGINT REFERENCES users(id) ON DELETE SET NULL,
    case_type        VARCHAR(16) NOT NULL DEFAULT 'civil',
    received_via     VARCHAR(16) NOT NULL DEFAULT 'direct',
    title            VARCHAR(240) NOT NULL,
    status           VARCHAR(32) NOT NULL DEFAULT 'pending',
    is_urgent        BOOLEAN NOT NULL DEFAULT FALSE,
    received_date    DATE NOT NULL DEFAULT CURRENT_DATE,
    due_date         DATE,
    completed_date   DATE,
    rejection_reason TEXT,
    metadata         JSONB NOT NULL DEFAULT '{}'::jsonb,
    created_at       TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_cases_type CHECK (case_type IN ('civil', 'criminal')),
    CONSTRAINT chk_cases_received_via CHECK (received_via IN ('AG', 'direct')),
    CONSTRAINT chk_cases_status CHECK (status IN ('pending', 'approved', 'rejected', 'assigned', 'returned', 'complied'))
);

CREATE INDEX IF NOT EXISTS idx_cases_court_status ON cases(court_id, status);
CREATE INDEX IF NOT EXISTS idx_cases_assigned_to ON cases(assigned_to);
CREATE INDEX IF NOT EXISTS idx_cases_due_date ON cases(due_date);
CREATE INDEX IF NOT EXISTS idx_cases_metadata_gin ON cases USING GIN (metadata);

CREATE TABLE IF NOT EXISTS assignments (
    id            BIGSERIAL PRIMARY KEY,
    case_id       BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    assigned_to   BIGINT NOT NULL REFERENCES users(id),
    assigned_by   BIGINT REFERENCES users(id) ON DELETE SET NULL,
    assigned_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    returned_at   TIMESTAMPTZ,
    return_reason TEXT,
    is_current    BOOLEAN NOT NULL DEFAULT TRUE
);
CREATE INDEX IF NOT EXISTS idx_assignments_case_current ON assignments(case_id, is_current);

CREATE TABLE IF NOT EXISTS hearings (
    id           BIGSERIAL PRIMARY KEY,
    case_id      BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    hearing_date DATE NOT NULL,
    bench        VARCHAR(120),
    outcome      TEXT,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_hearings_date ON hearings(hearing_date);

CREATE TABLE IF NOT EXISTS counter_affidavits (
    id          BIGSERIAL PRIMARY KEY,
    case_id     BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    status      VARCHAR(32) NOT NULL DEFAULT 'not_filed',
    due_date    DATE,
    filed_date  DATE,
    remarks     TEXT,
    updated_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_counter_status CHECK (status IN ('not_filed', 'draft', 'vetted', 'filed'))
);

CREATE TABLE IF NOT EXISTS orders (
    id                  BIGSERIAL PRIMARY KEY,
    case_id             BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    order_date          DATE,
    order_status        VARCHAR(32) NOT NULL DEFAULT 'awaited',
    order_copy_uploaded BOOLEAN NOT NULL DEFAULT FALSE,
    compliance_due_date DATE,
    summary             TEXT,
    CONSTRAINT chk_orders_status CHECK (order_status IN ('awaited', 'interim', 'final', 'complied'))
);

CREATE TABLE IF NOT EXISTS contempt (
    id                BIGSERIAL PRIMARY KEY,
    case_id           BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    contempt_number   VARCHAR(64),
    status            VARCHAR(32) NOT NULL DEFAULT 'none',
    due_date          DATE,
    remarks           TEXT,
    CONSTRAINT chk_contempt_status CHECK (status IN ('none', 'notice_issued', 'pending', 'closed'))
);

CREATE TABLE IF NOT EXISTS appeals (
    id            BIGSERIAL PRIMARY KEY,
    case_id       BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    appeal_type   VARCHAR(24) NOT NULL,
    status        VARCHAR(32) NOT NULL DEFAULT 'proposed',
    filing_limit  DATE,
    filed_date    DATE,
    CONSTRAINT chk_appeals_type CHECK (appeal_type IN ('appeal', 'review', 'slp')),
    CONSTRAINT chk_appeals_status CHECK (status IN ('proposed', 'filed', 'dismissed', 'allowed'))
);

CREATE TABLE IF NOT EXISTS opinions (
    id           BIGSERIAL PRIMARY KEY,
    case_id      BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    sought_from  VARCHAR(120),
    status       VARCHAR(32) NOT NULL DEFAULT 'sought',
    sought_date  DATE,
    received_date DATE,
    summary      TEXT,
    CONSTRAINT chk_opinions_status CHECK (status IN ('sought', 'received', 'not_required'))
);

CREATE TABLE IF NOT EXISTS fee_bills (
    id           BIGSERIAL PRIMARY KEY,
    case_id      BIGINT NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
    counsel_name VARCHAR(120) NOT NULL,
    amount       NUMERIC(12,2) NOT NULL,
    status       VARCHAR(24) NOT NULL DEFAULT 'pending',
    reviewed_by  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at  TIMESTAMPTZ,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_fee_bills_amount CHECK (amount > 0),
    CONSTRAINT chk_fee_bills_status CHECK (status IN ('pending', 'approved', 'rejected'))
);
