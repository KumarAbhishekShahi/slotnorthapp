-- Settings that the guide describes but schema v1 has no column for.
ALTER TABLE clinics
  ADD COLUMN notify_new_booking TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'F02: email the practitioner',
  ADD COLUMN notify_form_submitted TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'F13: email staff',
  ADD COLUMN search_indexing TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'section 10: booking page in search engines',
  ADD COLUMN closes_at DATETIME NULL COMMENT 'F16: data is deleted after this time';
ALTER TABLE appointments
  ADD COLUMN offers_closed_at DATETIME NULL COMMENT 'F05: no more waitlist offers for this cancelled time';
ALTER TABLE subscriptions
  ADD COLUMN past_due_at DATETIME NULL COMMENT 'F17: start of the 14 days of grace';
