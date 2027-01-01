-- Jumamil Law System — 01 Schema (29 tables)
-- Generated from the same schema definition as 02_ERD.md and 03_DATA_DICTIONARY.md.
-- Target: MySQL 8.x or MariaDB 10.4+ (XAMPP). Engine InnoDB, utf8mb4_unicode_ci.
--
-- SAFE TO RUN: creates a NEW database. If `jumamil_law_restart` already exists, the very first
-- statement fails and nothing is changed. It never drops or overwrites anything.
-- Import from the phpMyAdmin HOME screen (no database selected).
--
CREATE DATABASE `jumamil_law_restart` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `jumamil_law_restart`;
SET NAMES utf8mb4;

-- roles: The two application roles: Office Staff and Managing Attorney.
CREATE TABLE `roles` (
  `role_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_name` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `uq_roles_name` (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- permissions: Named application capabilities (e.g. client.create).
CREATE TABLE `permissions` (
  `permission_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `permission_key` VARCHAR(100) NOT NULL,
  `module` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) NULL,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `uq_permissions_key` (`permission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- role_permissions: Which role holds which permission (many-to-many).
CREATE TABLE `role_permissions` (
  `role_id` BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_role_permissions_role_id` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_role_permissions_permission_id` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`permission_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- users: Office accounts (staff and attorney). Never deleted; deactivated instead. Clients have no account.
CREATE TABLE `users` (
  `user_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` BIGINT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `account_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  CONSTRAINT `fk_users_role_id` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_users_status` CHECK (account_status IN ('active','inactive')),
  CONSTRAINT `ck_users_mcp` CHECK (must_change_password IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- user_status_history: Every account create/deactivate/reactivate event.
CREATE TABLE `user_status_history` (
  `status_history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `from_status` VARCHAR(20) NULL,
  `to_status` VARCHAR(20) NOT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`status_history_id`),
  KEY `ix_ush_user` (`user_id`, `changed_at`),
  CONSTRAINT `fk_user_status_history_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_user_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_ush_to` CHECK (to_status IN ('active','inactive')),
  CONSTRAINT `ck_ush_from` CHECK (from_status IS NULL OR from_status IN ('active','inactive'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_types: Office-defined document categories. Inactive types stay for history.
CREATE TABLE `document_types` (
  `document_type_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type_name` VARCHAR(100) NOT NULL,
  `requires_registration` TINYINT(1) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`document_type_id`),
  UNIQUE KEY `uq_doctypes_name` (`type_name`),
  CONSTRAINT `ck_doctypes_active` CHECK (is_active IN (0,1)),
  CONSTRAINT `ck_doctypes_reg` CHECK (requires_registration IS NULL OR requires_registration IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- request_types: Office-defined service-request categories.
CREATE TABLE `request_types` (
  `request_type_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`request_type_id`),
  UNIQUE KEY `uq_reqtypes_name` (`type_name`),
  CONSTRAINT `ck_reqtypes_active` CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- clients: Reusable client records (walk-ins). Clients have no login.
CREATE TABLE `clients` (
  `client_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(200) NOT NULL,
  `contact_number` VARCHAR(50) NULL,
  `address` TEXT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`client_id`),
  KEY `ix_clients_name` (`full_name`),
  CONSTRAINT `fk_clients_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- requests: A service request / matter opened at intake. May start with no documents.
CREATE TABLE `requests` (
  `request_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_type_id` BIGINT UNSIGNED NOT NULL,
  `request_date` DATE NOT NULL,
  `remarks` TEXT NULL,
  `request_status` VARCHAR(20) NOT NULL DEFAULT 'open',
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`request_id`),
  KEY `ix_requests_status_date` (`request_status`, `request_date`),
  CONSTRAINT `fk_requests_request_type_id` FOREIGN KEY (`request_type_id`) REFERENCES `request_types` (`request_type_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_requests_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_requests_status` CHECK (request_status IN ('open','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- request_clients: Links a request to one or more clients, with the client's role in that request.
CREATE TABLE `request_clients` (
  `request_client_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` BIGINT UNSIGNED NOT NULL,
  `client_id` BIGINT UNSIGNED NOT NULL,
  `party_role` VARCHAR(50) NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`request_client_id`),
  UNIQUE KEY `uq_reqclients_pair` (`request_client_id`, `request_id`),
  KEY `ix_reqclients_client` (`client_id`, `request_id`),
  KEY `ix_reqclients_role` (`request_id`, `party_role`),
  CONSTRAINT `fk_request_clients_request_id` FOREIGN KEY (`request_id`) REFERENCES `requests` (`request_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_clients_client_id` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_clients_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- request_status_history: Open/completed/cancelled changes for a request, with optional reason.
CREATE TABLE `request_status_history` (
  `request_status_history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` BIGINT UNSIGNED NOT NULL,
  `from_status` VARCHAR(20) NULL,
  `to_status` VARCHAR(20) NOT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `reason` TEXT NULL,
  PRIMARY KEY (`request_status_history_id`),
  KEY `ix_rsh_request` (`request_id`, `changed_at`),
  CONSTRAINT `fk_request_status_history_request_id` FOREIGN KEY (`request_id`) REFERENCES `requests` (`request_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_rsh_to` CHECK (to_status IN ('open','completed','cancelled')),
  CONSTRAINT `ck_rsh_from` CHECK (from_status IS NULL OR from_status IN ('open','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- templates: Template families managed by the Managing Attorney.
CREATE TABLE `templates` (
  `template_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_name` VARCHAR(150) NOT NULL,
  `document_type_id` BIGINT UNSIGNED NOT NULL,
  `category` VARCHAR(100) NULL,
  `template_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`template_id`),
  CONSTRAINT `fk_templates_document_type_id` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`document_type_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_templates_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_templates_status` CHECK (template_status IN ('active','retired'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- template_versions: Each uploaded version of a template. Never edited after insert.
CREATE TABLE `template_versions` (
  `template_version_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_id` BIGINT UNSIGNED NOT NULL,
  `version_number` INT NOT NULL,
  `storage_location` VARCHAR(500) NOT NULL,
  `file_format` VARCHAR(20) NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL,
  `change_note` TEXT NULL,
  `uploaded_by` BIGINT UNSIGNED NOT NULL,
  `uploaded_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`template_version_id`),
  UNIQUE KEY `uq_tplver_number` (`template_id`, `version_number`),
  UNIQUE KEY `uq_tplver_storage` (`storage_location`),
  CONSTRAINT `fk_template_versions_template_id` FOREIGN KEY (`template_id`) REFERENCES `templates` (`template_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_template_versions_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_tplver_number` CHECK (version_number >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- request_documents: A document prepared within a request. Has its own lifecycle independent of the request.
CREATE TABLE `request_documents` (
  `request_document_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` BIGINT UNSIGNED NOT NULL,
  `document_type_id` BIGINT UNSIGNED NOT NULL,
  `template_version_id` BIGINT UNSIGNED NOT NULL,
  `completion_required` TINYINT(1) NOT NULL,
  `document_title` VARCHAR(255) NOT NULL,
  `document_status` VARCHAR(40) NOT NULL DEFAULT 'draft',
  `working_content` LONGTEXT NULL,
  `working_saved_by` BIGINT UNSIGNED NULL,
  `working_saved_at` DATETIME(6) NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`request_document_id`),
  UNIQUE KEY `uq_reqdocs_doc_request` (`request_document_id`, `request_id`),
  KEY `ix_reqdocs_request_status` (`request_id`, `document_status`),
  CONSTRAINT `fk_request_documents_request_id` FOREIGN KEY (`request_id`) REFERENCES `requests` (`request_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_documents_document_type_id` FOREIGN KEY (`document_type_id`) REFERENCES `document_types` (`document_type_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_documents_template_version_id` FOREIGN KEY (`template_version_id`) REFERENCES `template_versions` (`template_version_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_documents_working_saved_by` FOREIGN KEY (`working_saved_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_request_documents_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_reqdocs_status` CHECK (document_status IN ('draft','submitted_for_review','under_review','revision_required','resubmitted','approved_for_printing','awaiting_wet_ink_signature','signed_executed','cancelled')),
  CONSTRAINT `ck_reqdocs_completion` CHECK (completion_required IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_status_history: Every change of a document's status.
CREATE TABLE `document_status_history` (
  `history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `from_status` VARCHAR(40) NULL,
  `to_status` VARCHAR(40) NOT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `note` TEXT NULL,
  PRIMARY KEY (`history_id`),
  KEY `ix_dsh_doc` (`request_document_id`, `changed_at`),
  CONSTRAINT `fk_document_status_history_request_document_id` FOREIGN KEY (`request_document_id`) REFERENCES `request_documents` (`request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_status_history_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_dsh_to` CHECK (to_status IN ('draft','submitted_for_review','under_review','revision_required','resubmitted','approved_for_printing','awaiting_wet_ink_signature','signed_executed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_versions: Immutable submitted versions. Initial submission = v1; resubmission = next number. Drafts never create a row here.
CREATE TABLE `document_versions` (
  `version_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `version_number` INT NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`version_id`),
  UNIQUE KEY `uq_docver_number` (`request_document_id`, `version_number`),
  UNIQUE KEY `uq_docver_pair` (`version_id`, `request_document_id`),
  CONSTRAINT `fk_document_versions_request_document_id` FOREIGN KEY (`request_document_id`) REFERENCES `request_documents` (`request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_versions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_docver_number` CHECK (version_number >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- version_files: The stored file snapshot belonging to one submitted version.
CREATE TABLE `version_files` (
  `version_file_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version_id` BIGINT UNSIGNED NOT NULL,
  `storage_location` VARCHAR(500) NOT NULL,
  `file_format` VARCHAR(20) NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`version_file_id`),
  UNIQUE KEY `uq_verfile_version` (`version_id`),
  UNIQUE KEY `uq_verfile_storage` (`storage_location`),
  CONSTRAINT `fk_version_files_version_id` FOREIGN KEY (`version_id`) REFERENCES `document_versions` (`version_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_reviews: Attorney review decisions, each tied to an exact version. Never edited.
CREATE TABLE `document_reviews` (
  `review_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version_id` BIGINT UNSIGNED NOT NULL,
  `reviewer_id` BIGINT UNSIGNED NOT NULL,
  `decision` VARCHAR(30) NOT NULL,
  `comments` TEXT NULL,
  `reviewed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`review_id`),
  KEY `ix_reviews_version` (`version_id`, `reviewed_at`, `review_id`),
  CONSTRAINT `fk_document_reviews_version_id` FOREIGN KEY (`version_id`) REFERENCES `document_versions` (`version_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_reviews_reviewer_id` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_reviews_decision` CHECK (decision IN ('approved','revision_required')),
  CONSTRAINT `ck_reviews_comment` CHECK (decision <> 'revision_required' OR (comments IS NOT NULL AND CHAR_LENGTH(TRIM(comments)) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_signatories: People expected to sign a specific document (wet ink).
CREATE TABLE `document_signatories` (
  `document_signatory_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` BIGINT UNSIGNED NOT NULL,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `request_client_id` BIGINT UNSIGNED NULL,
  `signatory_name` VARCHAR(200) NOT NULL,
  `capacity` VARCHAR(100) NULL,
  `is_required` TINYINT(1) NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`document_signatory_id`),
  UNIQUE KEY `uq_sig_pair` (`document_signatory_id`, `request_document_id`),
  KEY `ix_sig_doc` (`request_document_id`, `is_required`),
  CONSTRAINT `fk_document_signatories_request_client_id` FOREIGN KEY (`request_client_id`) REFERENCES `request_clients` (`request_client_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_signatories_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_sig_doc_request` FOREIGN KEY (`request_document_id`, `request_id`) REFERENCES `request_documents` (`request_document_id`, `request_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_sig_reqclient_request` FOREIGN KEY (`request_client_id`, `request_id`) REFERENCES `request_clients` (`request_client_id`, `request_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_sig_required` CHECK (is_required IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_prints: Every print attempt. Printing is NOT signing and creates no execution record.
CREATE TABLE `document_prints` (
  `print_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `printed_version_id` BIGINT UNSIGNED NOT NULL,
  `printed_by` BIGINT UNSIGNED NOT NULL,
  `attempted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `print_outcome` VARCHAR(20) NOT NULL,
  `outcome_note` TEXT NULL,
  PRIMARY KEY (`print_id`),
  KEY `ix_prints_doc` (`request_document_id`, `attempted_at`),
  CONSTRAINT `fk_document_prints_printed_by` FOREIGN KEY (`printed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_prints_version_doc` FOREIGN KEY (`printed_version_id`, `request_document_id`) REFERENCES `document_versions` (`version_id`, `request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_executions: Wet-ink signing events, one per signatory, confirmed by the Managing Attorney.
CREATE TABLE `document_executions` (
  `execution_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `document_signatory_id` BIGINT UNSIGNED NOT NULL,
  `actual_signed_date` DATE NOT NULL,
  `confirmed_by` BIGINT UNSIGNED NOT NULL,
  `recorded_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`execution_id`),
  UNIQUE KEY `uq_exec_signatory` (`document_signatory_id`),
  KEY `ix_exec_doc` (`request_document_id`),
  CONSTRAINT `fk_document_executions_confirmed_by` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_exec_sig_doc` FOREIGN KEY (`document_signatory_id`, `request_document_id`) REFERENCES `document_signatories` (`document_signatory_id`, `request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_registrations: System copy of the physical Notarial Register entry. Entered manually; never generated. Whether a document may have several is unresolved (A7).
CREATE TABLE `document_registrations` (
  `registration_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `official_document_number` VARCHAR(100) NULL,
  `register_book_number` VARCHAR(50) NULL,
  `register_page_number` VARCHAR(50) NULL,
  `register_series_year` VARCHAR(20) NULL,
  `recorded_by` BIGINT UNSIGNED NOT NULL,
  `recorded_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`registration_id`),
  KEY `ix_reg_series_docno` (`register_series_year`, `official_document_number`),
  KEY `ix_reg_book_page` (`register_book_number`, `register_page_number`),
  CONSTRAINT `fk_document_registrations_request_document_id` FOREIGN KEY (`request_document_id`) REFERENCES `request_documents` (`request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_registrations_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_reg_any` CHECK (official_document_number IS NOT NULL OR register_book_number IS NOT NULL OR register_page_number IS NOT NULL OR register_series_year IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- registration_changes: Before/after record of every registration correction.
CREATE TABLE `registration_changes` (
  `change_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `registration_id` BIGINT UNSIGNED NOT NULL,
  `previous_document_number` VARCHAR(100) NULL,
  `previous_book_number` VARCHAR(50) NULL,
  `previous_page_number` VARCHAR(50) NULL,
  `previous_series_year` VARCHAR(20) NULL,
  `new_document_number` VARCHAR(100) NULL,
  `new_book_number` VARCHAR(50) NULL,
  `new_page_number` VARCHAR(50) NULL,
  `new_series_year` VARCHAR(20) NULL,
  `reason` TEXT NOT NULL,
  `instruction_note` TEXT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`change_id`),
  CONSTRAINT `fk_registration_changes_registration_id` FOREIGN KEY (`registration_id`) REFERENCES `document_registrations` (`registration_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_registration_changes_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_regchg_reason` CHECK (CHAR_LENGTH(TRIM(reason)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- document_type_changes: Correction history when a document's type was changed.
CREATE TABLE `document_type_changes` (
  `change_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `previous_type_id` BIGINT UNSIGNED NOT NULL,
  `new_type_id` BIGINT UNSIGNED NOT NULL,
  `reason` TEXT NOT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`change_id`),
  CONSTRAINT `fk_document_type_changes_request_document_id` FOREIGN KEY (`request_document_id`) REFERENCES `request_documents` (`request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_type_changes_previous_type_id` FOREIGN KEY (`previous_type_id`) REFERENCES `document_types` (`document_type_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_type_changes_new_type_id` FOREIGN KEY (`new_type_id`) REFERENCES `document_types` (`document_type_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_document_type_changes_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_typechg_diff` CHECK (new_type_id <> previous_type_id),
  CONSTRAINT `ck_typechg_reason` CHECK (CHAR_LENGTH(TRIM(reason)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- scanned_files: Original uploaded scans. Never modified. May hold several documents.
CREATE TABLE `scanned_files` (
  `scanned_file_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `original_filename` VARCHAR(255) NOT NULL,
  `storage_location` VARCHAR(500) NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL,
  `page_count` INT NOT NULL,
  `uploaded_by` BIGINT UNSIGNED NOT NULL,
  `uploaded_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`scanned_file_id`),
  UNIQUE KEY `uq_scans_storage` (`storage_location`),
  CONSTRAINT `fk_scanned_files_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_scans_pages` CHECK (page_count >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- archived_documents: Links an executed document to a page range of a scan. Superseded rows are kept. Whether only one may be active is unresolved (A20).
CREATE TABLE `archived_documents` (
  `archived_document_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scanned_file_id` BIGINT UNSIGNED NOT NULL,
  `request_document_id` BIGINT UNSIGNED NOT NULL,
  `page_start` INT NOT NULL,
  `page_end` INT NOT NULL,
  `archive_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `superseded_by_user_id` BIGINT UNSIGNED NULL,
  `superseded_at` DATETIME(6) NULL,
  `supersede_reason` TEXT NULL,
  PRIMARY KEY (`archived_document_id`),
  KEY `ix_arch_doc` (`request_document_id`, `archive_status`),
  CONSTRAINT `fk_archived_documents_scanned_file_id` FOREIGN KEY (`scanned_file_id`) REFERENCES `scanned_files` (`scanned_file_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_archived_documents_request_document_id` FOREIGN KEY (`request_document_id`) REFERENCES `request_documents` (`request_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_archived_documents_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_archived_documents_superseded_by_user_id` FOREIGN KEY (`superseded_by_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_arch_pages` CHECK (page_start >= 1 AND page_end >= page_start),
  CONSTRAINT `ck_arch_status` CHECK ((archive_status = 'active' AND superseded_by_user_id IS NULL AND superseded_at IS NULL AND supersede_reason IS NULL) OR (archive_status = 'superseded' AND superseded_by_user_id IS NOT NULL AND superseded_at IS NOT NULL AND supersede_reason IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- archive_metadata: Manually entered, human-verified details for an archived document. Separate from the register copy.
CREATE TABLE `archive_metadata` (
  `archive_metadata_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `archived_document_id` BIGINT UNSIGNED NOT NULL,
  `document_date` DATE NULL,
  `official_document_number` VARCHAR(100) NULL,
  `register_book_number` VARCHAR(50) NULL,
  `register_page_number` VARCHAR(50) NULL,
  `register_series_year` VARCHAR(20) NULL,
  `verification_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `verified_by` BIGINT UNSIGNED NULL,
  `verified_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`archive_metadata_id`),
  UNIQUE KEY `uq_archmeta_archive` (`archived_document_id`),
  CONSTRAINT `fk_archive_metadata_archived_document_id` FOREIGN KEY (`archived_document_id`) REFERENCES `archived_documents` (`archived_document_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_archive_metadata_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_archmeta_verif` CHECK ((verification_status = 'pending' AND verified_by IS NULL AND verified_at IS NULL) OR (verification_status = 'verified' AND verified_by IS NOT NULL AND verified_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- archive_metadata_changes: Before/after record of archive metadata corrections.
CREATE TABLE `archive_metadata_changes` (
  `change_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `archive_metadata_id` BIGINT UNSIGNED NOT NULL,
  `previous_document_date` DATE NULL,
  `previous_document_number` VARCHAR(100) NULL,
  `previous_book_number` VARCHAR(50) NULL,
  `previous_page_number` VARCHAR(50) NULL,
  `previous_series_year` VARCHAR(20) NULL,
  `new_document_date` DATE NULL,
  `new_document_number` VARCHAR(100) NULL,
  `new_book_number` VARCHAR(50) NULL,
  `new_page_number` VARCHAR(50) NULL,
  `new_series_year` VARCHAR(20) NULL,
  `reason` TEXT NOT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `changed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`change_id`),
  CONSTRAINT `fk_archive_metadata_changes_archive_metadata_id` FOREIGN KEY (`archive_metadata_id`) REFERENCES `archive_metadata` (`archive_metadata_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_archive_metadata_changes_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_archchg_reason` CHECK (CHAR_LENGTH(TRIM(reason)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- activity_logs: Audit trail of important actions. Only the Managing Attorney may view.
CREATE TABLE `activity_logs` (
  `log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `activity_type` VARCHAR(50) NOT NULL,
  `description` TEXT NOT NULL,
  `related_record_type` VARCHAR(50) NULL,
  `related_record_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`log_id`),
  KEY `ix_activity_related` (`related_record_type`, `related_record_id`),
  KEY `ix_activity_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_activity_logs_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `ck_activity_pair` CHECK ((related_record_type IS NULL AND related_record_id IS NULL) OR (related_record_type IS NOT NULL AND related_record_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
