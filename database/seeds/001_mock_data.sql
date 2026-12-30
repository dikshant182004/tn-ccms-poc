-- 001_mock_data.sql (richer idempotent mock data; passwords set by migrate.php using Argon2id)

INSERT INTO roles (code, label) VALUES
    ('admin', 'Admin'),
    ('dealing_hand', 'Dealing Hand')
ON CONFLICT (code) DO NOTHING;

INSERT INTO sections (code, name) VALUES
    ('SEC-LAW-01', 'Litigation & Writs Section'),
    ('SEC-SVC-02', 'Service & Establishment Section'),
    ('SEC-REV-03', 'Revenue & Land Section')
ON CONFLICT (code) DO NOTHING;

INSERT INTO designations (code, title) VALUES
    ('DES-US', 'Under Secretary (Legal)'),
    ('DES-ASO', 'Assistant Section Officer')
ON CONFLICT (code) DO NOTHING;

INSERT INTO courts (code, name, established, seat_city) VALUES
    ('MHC', 'Madras High Court', 1862, 'Chennai'),
    ('MB',  'Madurai Bench', 2004, 'Madurai'),
    ('SC',  'Supreme Court', 1950, 'New Delhi')
ON CONFLICT (code) DO NOTHING;

-- Rich cases across all 3 courts, statuses, urgency tiers, and sections
INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'WP(MD)/2026/1042', ct.id, s.id, 'civil', 'AG', 'Service Regularisation Writ Petition', 'assigned', TRUE, CURRENT_DATE - 10, CURRENT_DATE + 2, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MB' AND s.code = 'SEC-SVC-02'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'WP/2026/3891', ct.id, s.id, 'civil', 'direct', 'Land Acquisition Compensation Appeal', 'pending', TRUE, CURRENT_DATE, CURRENT_DATE - 2, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MHC' AND s.code = 'SEC-REV-03'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, completed_date, metadata)
SELECT 'WA/2026/512', ct.id, s.id, 'civil', 'AG', 'Tender Eligibility Writ Appeal', 'complied', FALSE, CURRENT_DATE - 20, CURRENT_DATE + 9, CURRENT_DATE, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MHC' AND s.code = 'SEC-LAW-01'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'SLP(C)/2026/441', ct.id, s.id, 'civil', 'AG', 'Special Leave Petition on Pension Rules', 'assigned', TRUE, CURRENT_DATE - 5, CURRENT_DATE + 15, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'SC' AND s.code = 'SEC-SVC-02'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, rejection_reason, metadata)
SELECT 'CRL.OP/2026/774', ct.id, s.id, 'criminal', 'direct', 'Quash Petition under Section 482', 'rejected', FALSE, CURRENT_DATE - 3, CURRENT_DATE + 20, 'Insufficient annexures', '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MHC' AND s.code = 'SEC-LAW-01'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'CONT.P(MD)/2026/88', ct.id, s.id, 'civil', 'direct', 'Contempt Petition for Order Compliance', 'assigned', TRUE, CURRENT_DATE - 8, CURRENT_DATE + 4, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MB' AND s.code = 'SEC-LAW-01'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'WP/2026/4210', ct.id, s.id, 'civil', 'AG', 'Municipal Tax Assessment Challenge', 'approved', FALSE, CURRENT_DATE - 14, CURRENT_DATE + 7, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MHC' AND s.code = 'SEC-REV-03'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, completed_date, metadata)
SELECT 'WP(MD)/2026/1190', ct.id, s.id, 'civil', 'direct', 'School Grant-in-Aid Disbursal', 'complied', FALSE, CURRENT_DATE - 32, CURRENT_DATE - 4, CURRENT_DATE - 1, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MB' AND s.code = 'SEC-SVC-02'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'CA/2026/190', ct.id, s.id, 'civil', 'AG', 'Inter-State Water Allocation Appeal', 'pending', TRUE, CURRENT_DATE - 1, CURRENT_DATE + 1, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'SC' AND s.code = 'SEC-LAW-01'
ON CONFLICT (case_number) DO NOTHING;

INSERT INTO cases (case_number, court_id, section_id, case_type, received_via, title, status, is_urgent, received_date, due_date, metadata)
SELECT 'WP/2026/4555', ct.id, s.id, 'civil', 'direct', 'Public Works Contract Extension Dispute', 'assigned', FALSE, CURRENT_DATE, CURRENT_DATE + 18, '{"source":"mock"}'::jsonb
FROM courts ct, sections s WHERE ct.code = 'MHC' AND s.code = 'SEC-REV-03'
ON CONFLICT (case_number) DO NOTHING;

-- Seed child records for realistic registers and alerts
INSERT INTO contempt (case_id, contempt_number, status, due_date, remarks)
SELECT id, 'CONT-88/2026', 'notice_issued', CURRENT_DATE + 5, 'Statutory notice received'
FROM cases WHERE case_number = 'CONT.P(MD)/2026/88'
  AND NOT EXISTS (SELECT 1 FROM contempt WHERE contempt_number = 'CONT-88/2026');

INSERT INTO counter_affidavits (case_id, status, due_date, filed_date, remarks)
SELECT id, 'filed', CURRENT_DATE - 2, CURRENT_DATE - 3, 'Counter vetted and filed'
FROM cases WHERE case_number = 'WP(MD)/2026/1042'
  AND NOT EXISTS (SELECT 1 FROM counter_affidavits WHERE case_id = cases.id);

INSERT INTO hearings (case_id, hearing_date, bench, outcome)
SELECT id, CURRENT_DATE + 2, 'Division Bench I', 'Listed for counter submission'
FROM cases WHERE case_number = 'WP(MD)/2026/1042'
  AND NOT EXISTS (SELECT 1 FROM hearings WHERE case_id = cases.id);

INSERT INTO fee_bills (case_id, counsel_name, amount, status)
SELECT id, 'Adv. R. Subramanian', 18500.00, 'pending'
FROM cases WHERE case_number = 'WP/2026/3891'
  AND NOT EXISTS (SELECT 1 FROM fee_bills WHERE case_id = cases.id);

INSERT INTO fee_bills (case_id, counsel_name, amount, status)
SELECT id, 'Adv. M. Lakshmi', 24000.00, 'approved'
FROM cases WHERE case_number = 'WA/2026/512'
  AND NOT EXISTS (SELECT 1 FROM fee_bills WHERE case_id = cases.id);

REFRESH MATERIALIZED VIEW mv_court_status_totals;
