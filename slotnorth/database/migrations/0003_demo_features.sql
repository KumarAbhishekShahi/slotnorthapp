-- Release 2: tables behind the demo-only features. They stay empty in pilot and live mode.
CREATE TABLE IF NOT EXISTS locations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  address_line VARCHAR(160) NOT NULL,
  city VARCHAR(80) NOT NULL,
  note_en VARCHAR(200) NOT NULL,
  note_fr VARCHAR(200) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_location (id, clinic_id),
  KEY ix_location_clinic (clinic_id, sort_order),
  CONSTRAINT fk_location_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinical_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  author_name VARCHAR(120) NOT NULL,
  body_enc BLOB NOT NULL,
  signed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_note_patient (patient_id, clinic_id, created_at),
  CONSTRAINT fk_cn_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS outcome_scores (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  pain TINYINT UNSIGNED NOT NULL COMMENT '0 to 10, as the patient says',
  function_score TINYINT UNSIGNED NOT NULL COMMENT '0 to 100, as the patient says',
  measured_on DATE NOT NULL,
  KEY ix_score_patient (patient_id, clinic_id, measured_on),
  CONSTRAINT fk_os_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exercises (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  exercise VARCHAR(30) NOT NULL,
  repeats TINYINT UNSIGNED NOT NULL,
  days_done VARCHAR(400) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_exercise (patient_id, exercise),
  CONSTRAINT fk_ex_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  appointment_id BIGINT UNSIGNED NOT NULL,
  subtotal_cents INT UNSIGNED NOT NULL,
  tax_cents INT UNSIGNED NOT NULL,
  total_cents INT UNSIGNED NOT NULL,
  covered_cents INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'paid by an insurer',
  status ENUM('open','paid','refunded') NOT NULL DEFAULT 'open',
  issued_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  UNIQUE KEY uq_invoice_visit (appointment_id),
  KEY ix_invoice_clinic (clinic_id, status, issued_at),
  CONSTRAINT fk_inv_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  amount_cents INT UNSIGNED NOT NULL,
  method ENUM('approved_card','declined_card','insurer') NOT NULL,
  outcome ENUM('approved','declined','refunded') NOT NULL,
  is_simulated TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  KEY ix_payment_invoice (invoice_id, created_at),
  CONSTRAINT fk_pay_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  insurer VARCHAR(30) NOT NULL,
  status ENUM('sent','approved','partly','refused') NOT NULL DEFAULT 'sent',
  covered_cents INT UNSIGNED NOT NULL DEFAULT 0,
  sent_at DATETIME NOT NULL,
  decided_at DATETIME NULL,
  UNIQUE KEY uq_claim_invoice (invoice_id),
  CONSTRAINT fk_claim_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  author ENUM('patient','staff') NOT NULL,
  author_name VARCHAR(120) NOT NULL,
  body_enc BLOB NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pm_patient (patient_id, clinic_id, created_at),
  KEY ix_pm_unread (clinic_id, author, read_at),
  CONSTRAINT fk_pm_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agent_calls (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NULL,
  channel ENUM('phone','chat') NOT NULL,
  locale VARCHAR(10) NOT NULL,
  outcome ENUM('open','booked','moved','cancelled','waitlist','message','answered','emergency') NOT NULL DEFAULT 'open',
  transcript_enc MEDIUMBLOB NOT NULL,
  started_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_call_clinic (clinic_id, started_at),
  CONSTRAINT fk_call_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_call_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS connections (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  service VARCHAR(30) NOT NULL,
  synced_at DATETIME NOT NULL,
  items INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_connection (clinic_id, service),
  CONSTRAINT fk_conn_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visit_feedback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  appointment_id BIGINT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  comment_enc BLOB NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_feedback_visit (appointment_id),
  KEY ix_feedback_clinic (clinic_id, created_at),
  CONSTRAINT fk_fb_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_fb_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
