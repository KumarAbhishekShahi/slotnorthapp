-- SlotNorth schema v1. MariaDB 10.6+ or MySQL 8.0+. All DATETIME values are UTC.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE clinics (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL,
  name VARCHAR(120) NOT NULL,
  country CHAR(2) NOT NULL DEFAULT 'CA',
  province CHAR(2) NOT NULL DEFAULT 'ON',
  address_line VARCHAR(160) NULL,
  city VARCHAR(80) NULL,
  postal_code VARCHAR(10) NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(190) NOT NULL,
  timezone VARCHAR(40) NOT NULL DEFAULT 'America/Toronto',
  default_locale VARCHAR(10) NOT NULL DEFAULT 'en-CA',
  logo_path VARCHAR(190) NULL,
  cancellation_policy_en TEXT NULL,
  cancellation_policy_fr TEXT NULL,
  privacy_contact_name VARCHAR(120) NULL,
  privacy_contact_email VARCHAR(190) NULL,
  min_notice_minutes INT UNSIGNED NOT NULL DEFAULT 120,
  max_days_ahead SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  cancel_cutoff_minutes INT UNSIGNED NOT NULL DEFAULT 1440,
  reminder_email_hours SMALLINT UNSIGNED NOT NULL DEFAULT 48,
  reminder_sms_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24,
  retention_years TINYINT UNSIGNED NOT NULL DEFAULT 10,
  reception_can_view_forms TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('setup','live','read_only','suspended','closed') NOT NULL DEFAULT 'setup',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  agreement_version VARCHAR(20) NULL,
  agreement_accepted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_clinics_slug (slug),
  KEY ix_clinics_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  locale VARCHAR(10) NOT NULL DEFAULT 'en-CA',
  is_platform_admin TINYINT(1) NOT NULL DEFAULT 0,
  email_verified_at DATETIME NULL,
  totp_secret_enc VARBINARY(255) NULL,
  recovery_codes_json TEXT NULL,
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  marketing_opt_in_at DATETIME NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner','manager','reception','practitioner') NOT NULL,
  status ENUM('active','removed') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_memberships (clinic_id, user_id),
  KEY ix_memberships_user (user_id),
  CONSTRAINT fk_mem_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_mem_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auth_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  purpose ENUM('verify_email','reset_password','invite','change_email') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  clinic_id BIGINT UNSIGNED NULL,
  email VARCHAR(190) NOT NULL,
  role ENUM('owner','manager','reception','practitioner') NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_auth_token (token_hash),
  KEY ix_auth_email (email, purpose),
  CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tok_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  bucket CHAR(64) NOT NULL PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  window_ends_at DATETIME NOT NULL,
  KEY ix_rate_window (window_ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE practitioners (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  display_name VARCHAR(120) NOT NULL,
  title_en VARCHAR(80) NOT NULL,
  title_fr VARCHAR(80) NULL,
  languages VARCHAR(120) NULL,
  accepts_online TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_prac_clinic (id, clinic_id),
  KEY ix_prac_clinic (clinic_id, active, sort_order),
  CONSTRAINT fk_prac_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_prac_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  name_en VARCHAR(100) NOT NULL,
  name_fr VARCHAR(100) NULL,
  description_en VARCHAR(400) NULL,
  description_fr VARCHAR(400) NULL,
  duration_min SMALLINT UNSIGNED NOT NULL,
  buffer_min SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  price_cents INT UNSIGNED NULL,
  tax_note ENUM('plus_tax','no_tax','not_shown') NOT NULL DEFAULT 'not_shown',
  bookable_online TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_service_clinic (id, clinic_id),
  KEY ix_service_clinic (clinic_id, active, sort_order),
  CONSTRAINT fk_service_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE practitioner_services (
  clinic_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (practitioner_id, service_id),
  KEY ix_ps_service (service_id, clinic_id),
  CONSTRAINT fk_ps_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE CASCADE,
  CONSTRAINT fk_ps_service FOREIGN KEY (service_id, clinic_id) REFERENCES services(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE availability_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '1 Monday to 7 Sunday',
  start_local TIME NOT NULL,
  end_local TIME NOT NULL,
  KEY ix_avail (practitioner_id, weekday),
  CONSTRAINT fk_avail_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE availability_exceptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NULL COMMENT 'NULL means the whole clinic',
  kind ENUM('closed','extra') NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  label VARCHAR(80) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_exc (clinic_id, starts_at, ends_at),
  CONSTRAINT fk_exc_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_exc_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE patients (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  preferred_name VARCHAR(80) NULL,
  date_of_birth_enc VARBINARY(255) NOT NULL,
  dob_hash CHAR(64) NOT NULL COMMENT 'keyed hash for exact match only',
  email VARCHAR(190) NULL,
  phone VARCHAR(20) NULL,
  locale VARCHAR(10) NOT NULL DEFAULT 'en-CA',
  contact_name VARCHAR(120) NULL COMMENT 'person booking for a child or dependant',
  contact_relationship ENUM('parent','guardian','caregiver','other') NULL,
  notes_enc BLOB NULL,
  email_opt_out TINYINT(1) NOT NULL DEFAULT 0,
  sms_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  possible_duplicate_of BIGINT UNSIGNED NULL,
  last_visit_at DATETIME NULL,
  retain_until DATE NULL,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_patient_clinic (id, clinic_id),
  KEY ix_patient_name (clinic_id, last_name, first_name),
  KEY ix_patient_email (clinic_id, email),
  KEY ix_patient_phone (clinic_id, phone),
  KEY ix_patient_match (clinic_id, dob_hash),
  CONSTRAINT fk_patient_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL,
  clinic_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  blocks_until DATETIME NOT NULL COMMENT 'ends_at plus buffer',
  status ENUM('booked','arrived','completed','no_show','cancelled') NOT NULL DEFAULT 'booked',
  source ENUM('online','staff','waitlist') NOT NULL,
  locale VARCHAR(10) NOT NULL DEFAULT 'en-CA',
  cancelled_by ENUM('patient','clinic') NULL,
  cancel_reason VARCHAR(200) NULL,
  cancelled_at DATETIME NULL,
  late_cancel TINYINT(1) NOT NULL DEFAULT 0,
  link_version INT UNSIGNED NOT NULL DEFAULT 1,
  idempotency_key CHAR(64) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_appt_public (public_id),
  UNIQUE KEY uq_appt_idem (clinic_id, idempotency_key),
  KEY ix_appt_overlap (practitioner_id, starts_at, blocks_until),
  KEY ix_appt_day (clinic_id, starts_at, status),
  KEY ix_appt_patient (patient_id, clinic_id, starts_at),
  CONSTRAINT fk_appt_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE RESTRICT,
  CONSTRAINT fk_appt_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE RESTRICT,
  CONSTRAINT fk_appt_service FOREIGN KEY (service_id, clinic_id) REFERENCES services(id, clinic_id) ON DELETE RESTRICT,
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE RESTRICT,
  CONSTRAINT fk_appt_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  appointment_id BIGINT UNSIGNED NOT NULL,
  event ENUM('created','rescheduled','cancelled','status_changed') NOT NULL,
  actor ENUM('patient','staff','system') NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  from_value VARCHAR(60) NULL,
  to_value VARCHAR(60) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_ae_appt (appointment_id, created_at),
  CONSTRAINT fk_ae_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE form_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NULL COMMENT 'NULL means a platform starter template',
  name VARCHAR(120) NOT NULL,
  current_version INT UNSIGNED NOT NULL DEFAULT 1,
  archived_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY ix_ft_clinic (clinic_id, archived_at),
  CONSTRAINT fk_ft_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE form_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  template_id BIGINT UNSIGNED NOT NULL,
  version INT UNSIGNED NOT NULL,
  structure_json LONGTEXT NOT NULL COMMENT 'question keys, types, options and rules, no wording',
  published_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_fv (template_id, version),
  CONSTRAINT fk_fv_template FOREIGN KEY (template_id) REFERENCES form_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE form_translations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  form_version_id BIGINT UNSIGNED NOT NULL,
  locale VARCHAR(10) NOT NULL,
  strings_json LONGTEXT NOT NULL COMMENT 'wording keyed by question and option',
  approved_at DATETIME NULL,
  approved_by VARCHAR(120) NULL,
  UNIQUE KEY uq_ftr (form_version_id, locale),
  CONSTRAINT fk_ftr_version FOREIGN KEY (form_version_id) REFERENCES form_versions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_forms (
  service_id BIGINT UNSIGNED NOT NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  applies_to ENUM('new_patients','every_visit') NOT NULL DEFAULT 'new_patients',
  PRIMARY KEY (service_id, template_id),
  CONSTRAINT fk_sf_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
  CONSTRAINT fk_sf_template FOREIGN KEY (template_id) REFERENCES form_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE form_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  appointment_id BIGINT UNSIGNED NULL,
  form_version_id BIGINT UNSIGNED NOT NULL,
  status ENUM('sent','in_progress','submitted','reviewed','void') NOT NULL DEFAULT 'sent',
  locale VARCHAR(10) NOT NULL,
  dob_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  link_version INT UNSIGNED NOT NULL DEFAULT 1,
  expires_at DATETIME NOT NULL,
  submitted_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_fa_public (public_id),
  KEY ix_fa_clinic (clinic_id, status, created_at),
  KEY ix_fa_patient (patient_id, clinic_id),
  KEY ix_fa_appt (appointment_id),
  CONSTRAINT fk_fa_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE RESTRICT,
  CONSTRAINT fk_fa_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  CONSTRAINT fk_fa_version FOREIGN KEY (form_version_id) REFERENCES form_versions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE form_responses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  assignment_id BIGINT UNSIGNED NOT NULL,
  answers_enc MEDIUMBLOB NOT NULL,
  last_step SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  signed_name VARCHAR(120) NULL,
  is_final TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_fr_assignment (assignment_id),
  CONSTRAINT fk_fr_assignment FOREIGN KEY (assignment_id) REFERENCES form_assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE waitlist_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NULL COMMENT 'NULL means any practitioner',
  existing_appointment_id BIGINT UNSIGNED NULL COMMENT 'released if an earlier offer is accepted',
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  weekdays VARCHAR(13) NOT NULL DEFAULT '1,2,3,4,5,6,7',
  day_part ENUM('any','morning','afternoon','evening') NOT NULL DEFAULT 'any',
  offers_sent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','booked','left','expired') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_wl_public (public_id),
  KEY ix_wl_match (clinic_id, service_id, status, created_at),
  CONSTRAINT fk_wl_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE RESTRICT,
  CONSTRAINT fk_wl_service FOREIGN KEY (service_id, clinic_id) REFERENCES services(id, clinic_id) ON DELETE CASCADE,
  CONSTRAINT fk_wl_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE CASCADE,
  CONSTRAINT fk_wl_appt FOREIGN KEY (existing_appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE waitlist_offers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL,
  clinic_id BIGINT UNSIGNED NOT NULL,
  entry_id BIGINT UNSIGNED NOT NULL,
  practitioner_id BIGINT UNSIGNED NOT NULL,
  freed_appointment_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  blocks_until DATETIME NOT NULL,
  round TINYINT UNSIGNED NOT NULL,
  status ENUM('open','accepted','declined','expired','withdrawn') NOT NULL DEFAULT 'open',
  expires_at DATETIME NOT NULL,
  responded_at DATETIME NULL,
  booked_appointment_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_wo_public (public_id),
  UNIQUE KEY uq_wo_round (freed_appointment_id, round),
  KEY ix_wo_open (status, expires_at),
  KEY ix_wo_overlap (practitioner_id, status, starts_at),
  CONSTRAINT fk_wo_entry FOREIGN KEY (entry_id) REFERENCES waitlist_entries(id) ON DELETE CASCADE,
  CONSTRAINT fk_wo_prac FOREIGN KEY (practitioner_id, clinic_id) REFERENCES practitioners(id, clinic_id) ON DELETE CASCADE,
  CONSTRAINT fk_wo_freed FOREIGN KEY (freed_appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  CONSTRAINT fk_wo_booked FOREIGN KEY (booked_appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NULL,
  patient_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  kind ENUM('privacy_notice','sms_reminders','waitlist_messages','marketing_email','clinic_agreement') NOT NULL,
  action ENUM('given','withdrawn') NOT NULL,
  wording_version VARCHAR(20) NOT NULL,
  locale VARCHAR(10) NOT NULL,
  ip_truncated VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_consent_patient (patient_id, kind, created_at),
  KEY ix_consent_user (user_id, kind, created_at),
  CONSTRAINT fk_consent_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_consent_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_consent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NULL,
  patient_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  appointment_id BIGINT UNSIGNED NULL,
  channel ENUM('email','sms') NOT NULL,
  template VARCHAR(60) NOT NULL,
  locale VARCHAR(10) NOT NULL,
  dedupe_key VARCHAR(120) NOT NULL,
  params_enc BLOB NULL COMMENT 'cleared once sent',
  status ENUM('queued','sending','sent','delivered','failed','skipped') NOT NULL DEFAULT 'queued',
  segments TINYINT UNSIGNED NOT NULL DEFAULT 0,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  send_after DATETIME NOT NULL,
  locked_until DATETIME NULL,
  provider_id VARCHAR(100) NULL,
  last_error VARCHAR(200) NULL,
  is_simulated TINYINT(1) NOT NULL DEFAULT 0,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_note_dedupe (dedupe_key),
  KEY ix_note_queue (status, send_after),
  KEY ix_note_usage (clinic_id, channel, sent_at),
  KEY ix_note_provider (provider_id),
  CONSTRAINT fk_note_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_note_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_note_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  plan ENUM('trial','solo','clinic') NOT NULL DEFAULT 'trial',
  status ENUM('trialing','active','past_due','cancelled') NOT NULL DEFAULT 'trialing',
  trial_ends_at DATETIME NULL,
  current_period_end DATETIME NULL,
  cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
  stripe_customer_id VARCHAR(80) NULL,
  stripe_subscription_id VARCHAR(80) NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_sub_clinic (clinic_id),
  UNIQUE KEY uq_sub_stripe (stripe_subscription_id),
  CONSTRAINT fk_sub_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stripe_events (
  event_id VARCHAR(80) NOT NULL PRIMARY KEY,
  type VARCHAR(80) NOT NULL,
  status ENUM('processing','done','failed') NOT NULL DEFAULT 'processing',
  received_at DATETIME NOT NULL,
  processed_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE privacy_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('access','correction','deletion') NOT NULL,
  status ENUM('open','completed','refused') NOT NULL DEFAULT 'open',
  detail_enc BLOB NULL,
  due_at DATETIME NOT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decision_note VARCHAR(400) NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pr_clinic (clinic_id, status, due_at),
  CONSTRAINT fk_pr_patient FOREIGN KEY (patient_id, clinic_id) REFERENCES patients(id, clinic_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NOT NULL,
  patient_id BIGINT UNSIGNED NULL COMMENT 'NULL means a full clinic export',
  requested_by BIGINT UNSIGNED NULL,
  status ENUM('queued','running','ready','failed','expired') NOT NULL DEFAULT 'queued',
  file_path VARCHAR(190) NULL,
  size_bytes BIGINT UNSIGNED NULL,
  expires_at DATETIME NULL,
  downloaded_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY ix_export (status, created_at),
  CONSTRAINT fk_export_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_export_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_export_user FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_tickets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  email VARCHAR(190) NOT NULL,
  subject VARCHAR(140) NOT NULL,
  category ENUM('question','problem','billing','privacy','feedback') NOT NULL,
  status ENUM('open','waiting','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_ticket (status, updated_at),
  CONSTRAINT fk_ticket_clinic FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
  CONSTRAINT fk_ticket_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id BIGINT UNSIGNED NOT NULL,
  author ENUM('customer','admin') NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_sm_ticket (ticket_id, created_at),
  CONSTRAINT fk_sm_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE content_pages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL,
  locale VARCHAR(10) NOT NULL,
  version VARCHAR(20) NOT NULL,
  title VARCHAR(140) NOT NULL,
  body_md MEDIUMTEXT NOT NULL,
  published_at DATETIME NULL,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_content (slug, locale, version),
  CONSTRAINT fk_content_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinic_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  actor ENUM('staff','patient','system','platform_admin') NOT NULL,
  action VARCHAR(60) NOT NULL,
  subject_type VARCHAR(40) NULL,
  subject_id BIGINT UNSIGNED NULL,
  detail VARCHAR(400) NULL COMMENT 'field names only, never patient values',
  ip_truncated VARCHAR(45) NULL,
  prev_hash CHAR(64) NOT NULL,
  row_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_audit_clinic (clinic_id, created_at),
  KEY ix_audit_subject (subject_type, subject_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cron_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job VARCHAR(60) NOT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  status ENUM('running','ok','failed') NOT NULL DEFAULT 'running',
  items INT UNSIGNED NOT NULL DEFAULT 0,
  message VARCHAR(400) NULL,
  KEY ix_cron (job, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE demo_translations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  source_locale VARCHAR(10) NOT NULL,
  source_text VARCHAR(400) NOT NULL,
  english_text VARCHAR(400) NOT NULL,
  outcome ENUM('success','failure','delay') NOT NULL DEFAULT 'success'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE schema_migrations (
  version VARCHAR(20) NOT NULL PRIMARY KEY,
  applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_migrations (version, applied_at) VALUES ('0001', UTC_TIMESTAMP());
