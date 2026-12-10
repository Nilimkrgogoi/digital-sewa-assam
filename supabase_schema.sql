-- =====================================================================
-- Digital Sewa Assam - Supabase (PostgreSQL) Schema & Seed Data
-- Run this in Supabase Dashboard -> SQL Editor (or let config/database.php
-- auto-create tables on first load).
-- =====================================================================

-- 1. Users table
CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    mobile VARCHAR(15) NOT NULL UNIQUE,
    email VARCHAR(150) DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    raw_password VARCHAR(255) DEFAULT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'user' CHECK (role IN ('user','admin')),
    auth_provider VARCHAR(30) DEFAULT 'email',
    platform_fee_paid SMALLINT NOT NULL DEFAULT 0,
    platform_fee_txn VARCHAR(100) DEFAULT NULL,
    platform_fee_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (platform_fee_status IN ('pending','verified','rejected')),
    status VARCHAR(20) NOT NULL DEFAULT 'processing' CHECK (status IN ('active','blocked','processing','pending')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS users_email_unique ON users (email) WHERE email IS NOT NULL;

-- 2. Services table
CREATE TABLE IF NOT EXISTS services (
    id SERIAL PRIMARY KEY,
    service_name VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    fee NUMERIC(10,2) DEFAULT 0.00,
    required_docs TEXT DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 3. Applications table
CREATE TABLE IF NOT EXISTS applications (
    id SERIAL PRIMARY KEY,
    application_id VARCHAR(30) NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    mobile VARCHAR(15) NOT NULL,
    email VARCHAR(150) DEFAULT NULL,
    district VARCHAR(100) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'submitted' CHECK (status IN ('submitted','under_review','approved','rejected','completed')),
    remarks TEXT DEFAULT NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (payment_status IN ('pending','paid','verified','rejected')),
    issued_document VARCHAR(500) DEFAULT NULL,
    document_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (document_status IN ('pending','verified','rejected')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_applications_user_id ON applications (user_id);
CREATE INDEX IF NOT EXISTS idx_applications_service_id ON applications (service_id);

-- 4. Application Documents table
CREATE TABLE IF NOT EXISTS application_documents (
    id SERIAL PRIMARY KEY,
    application_id INTEGER NOT NULL,
    document_number SMALLINT NOT NULL,
    document_name VARCHAR(100) DEFAULT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','verified','rejected')),
    rejection_reason TEXT DEFAULT NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_app_docs_application_id ON application_documents (application_id);

-- 5. Payments table
CREATE TABLE IF NOT EXISTS payments (
    id SERIAL PRIMARY KEY,
    application_id INTEGER NOT NULL,
    amount NUMERIC(10,2) NOT NULL,
    transaction_id VARCHAR(150) DEFAULT NULL,
    payment_method VARCHAR(50) DEFAULT NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (payment_status IN ('pending','paid','verified','failed','rejected')),
    utr_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (utr_status IN ('pending','verified','rejected')),
    verified_at TIMESTAMP DEFAULT NULL,
    verified_by INTEGER DEFAULT NULL,
    verification_remarks VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_payments_application_id ON payments (application_id);

-- 6. Password Resets table
CREATE TABLE IF NOT EXISTS password_resets (
    id SERIAL PRIMARY KEY,
    mobile VARCHAR(20) NOT NULL,
    otp VARCHAR(10) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    used SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_password_resets_mobile ON password_resets (mobile);

-- 7. System Settings table
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 8. Contact Inquiries table
CREATE TABLE IF NOT EXISTS contact_inquiries (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    mobile VARCHAR(20) NOT NULL,
    service_name VARCHAR(150) DEFAULT NULL,
    message TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'new' CHECK (status IN ('new','responded')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Default System Settings
INSERT INTO system_settings (setting_key, setting_value) VALUES
    ('bank_account_holder', 'Digital Sewa Assam Admin'),
    ('bank_account_no', '389201948201'),
    ('bank_ifsc', 'SBIN0000123'),
    ('bank_name', 'State Bank of India'),
    ('platform_fee', '50.00'),
    ('sms_gateway_api_key', ''),
    ('sms_gateway_provider', 'fast2sms'),
    ('sms_sender_id', 'TXTIND'),
    ('upi_id', '9613167470@upi'),
    ('upi_qr_image', '')
ON CONFLICT (setting_key) DO NOTHING;

-- Default Services Catalog
INSERT INTO services (id, service_name, description, fee, required_docs, status) VALUES
    (1, 'PAN Card Apply', 'New PAN card application and processing assistance', 280.00, NULL, 'active'),
    (2, 'PAN Card Correction', 'Correction and update of Name, Father''s Name, Date of Birth, Photo, Signature, or Address on existing PAN', 280.00, NULL, 'active'),
    (3, 'Voter Card', 'New voter ID card registration and EPIC download', 100.00, NULL, 'active'),
    (4, 'Voter Card Correction', 'Correction of Name, Age, Address, Photo, or Assembly Constituency in Voter ID (Form 8)', 100.00, NULL, 'active'),
    (5, 'Voter Certified Copy Apply', 'Official certified copy / extract of Electoral Roll (Voter List) from Assam Election Office', 120.00, NULL, 'active'),
    (6, 'Driving Licence', 'Learner and permanent driving licence application assistance', 7000.00, NULL, 'active'),
    (7, 'Income Certificate', 'Assam revenue department income certificate application', 200.00, NULL, 'active'),
    (8, 'Birth Certificate', 'Registration and issuance assistance for birth certificates', 1800.00, NULL, 'active'),
    (9, 'Bank Account Opening', 'Zero balance savings account assistance', 300.00, NULL, 'active'),
    (10, 'Caste Certificate', 'SC/ST/OBC caste certificate application', 300.00, NULL, 'active'),
    (11, 'Mobile Number Update', 'Aadhaar / Portal mobile number linking assistance', 100.00, NULL, 'active'),
    (12, 'ABHA Card Apply', 'Ayushman Bharat Health Account (ABHA) Digital Health Card generation, verification and card download', 50.00, NULL, 'active'),
    (13, 'eShram Card', 'Ministry of Labour & Employment e-Shram National Database of Unorganised Workers card registration and UAN download', 60.00, NULL, 'active'),
    (14, 'Jamabandi Land Document Apply', 'Assam Dharitree portal certified Jamabandi / Record of Rights (RoR) land document extract download', 150.00, NULL, 'active'),
    (15, 'Land Revenue (Khajana)', 'Online Assam e-Khajana mouza land revenue assessment, payment and official payment receipt generation', 100.00, NULL, 'active'),
    (16, 'CV / Resume Making', 'Professional curriculum vitae, job application resume, biodata formatting and PDF creation', 100.00, NULL, 'active'),
    (17, 'Sewa Setu - Employment Exchange', 'Government of Assam Sewa Setu portal Employment Exchange online registration, renewal and certificate generation', 100.00, NULL, 'active'),
    (18, 'Sewa Setu - Citizen Certificates', 'Assam Sewa Setu certificates: Bakijai, Permanent Resident Certificate (PRC), Senior Citizen, Non-Encumbrance', 150.00, NULL, 'active'),
    (19, 'CMAAA Apply', 'Chief Minister''s Atmanirbhar Asom Abhijan (CMAAA 2.0) online application, entrepreneurship subsidy & project documentation', 200.00, NULL, 'active'),
    (20, 'Farmer Registry', 'Assam Farmer Registry official entry & documentation', 100.00, NULL, 'active'),
    (21, 'PM Kisan', 'PM Kisan Samman Nidhi registration & eKYC verification', 100.00, NULL, 'active'),
    (22, 'Scholarship Apply', 'National & Assam post-matric/pre-matric scholarship apply', 100.00, NULL, 'active'),
    (23, 'College Admission', 'Online admission portal counseling & form filling', 100.00, NULL, 'active'),
    (24, 'Job Apply', 'State and Central Govt online vacancy application', 100.00, NULL, 'active'),
    (25, 'PM Surya Ghar Apply', 'PM Surya Ghar Muft Bijli Yojana rooftop solar application', 100.00, NULL, 'active'),
    (26, 'Other Services', 'General government citizen queries and miscellaneous digital forms', 50.00, NULL, 'active')
ON CONFLICT (id) DO NOTHING;

SELECT setval(pg_get_serial_sequence('services', 'id'), COALESCE((SELECT MAX(id) FROM services), 1));
SELECT setval(pg_get_serial_sequence('users', 'id'), COALESCE((SELECT MAX(id) FROM users), 1));
SELECT setval(pg_get_serial_sequence('applications', 'id'), COALESCE((SELECT MAX(id) FROM applications), 1));
SELECT setval(pg_get_serial_sequence('application_documents', 'id'), COALESCE((SELECT MAX(id) FROM application_documents), 1));
SELECT setval(pg_get_serial_sequence('payments', 'id'), COALESCE((SELECT MAX(id) FROM payments), 1));
