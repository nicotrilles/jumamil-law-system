-- Module 9: accounts, login audit events, one-time Attorney tokens, and permission grants.
-- Apply once to the existing Jumamil Law System database before deploying Module 9.

CREATE TABLE IF NOT EXISTS auth_events (
    auth_event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_type VARCHAR(40) NOT NULL,
    attempted_username VARCHAR(50) NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    target_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (auth_event_id),
    KEY idx_auth_events_created (created_at, auth_event_id),
    KEY idx_auth_events_type (event_type, created_at),
    KEY idx_auth_events_actor (actor_user_id, created_at),
    KEY idx_auth_events_target (target_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attorney_setup_tokens (
    setup_token_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_purpose VARCHAR(12) NOT NULL,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (setup_token_id),
    UNIQUE KEY uq_attorney_setup_token_hash (token_hash),
    KEY idx_attorney_setup_token_state (token_purpose, consumed_at, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The base reference-data file seeds roles, but not permission catalog entries.
INSERT IGNORE INTO permissions (permission_key, module, description) VALUES
    ('client.manage', 'clients', 'Add and edit client records.'),
    ('request.manage', 'requests', 'Open and manage requests and their clients.'),
    ('document.manage', 'documents', 'Create, edit, submit, and cancel documents.'),
    ('document.review', 'documents', 'Approve documents or request revisions.'),
    ('document.print', 'documents', 'Print approved document versions.'),
    ('document.signatories', 'documents', 'Manage document signatories.'),
    ('document.confirm_signing', 'documents', 'Confirm wet-ink signatures.'),
    ('registration.manage', 'documents', 'Record and correct notarial registration.'),
    ('archive.manage', 'archive', 'Upload scans and manage archive records.'),
    ('archive.verify', 'archive', 'Verify archive details against a scan.'),
    ('template.manage', 'templates', 'Manage templates and document types.'),
    ('accounts.manage', 'accounts', 'Manage application accounts.'),
    ('audit.view', 'audit', 'View audit history and export reports.'),
    ('permissions.manage', 'accounts', 'Change editable role-permission assignments.');

-- Restore the established Module 1–8 defaults if any known grants are absent.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
  FROM roles r
 CROSS JOIN permissions p
 WHERE ((r.role_name = 'Office Staff' AND p.permission_key IN (
        'client.manage', 'request.manage', 'document.manage', 'document.print',
        'document.signatories', 'registration.manage', 'archive.manage'
       ))
    OR (r.role_name = 'Managing Attorney' AND p.permission_key IN (
        'document.review', 'document.confirm_signing', 'archive.verify', 'template.manage',
        'accounts.manage', 'audit.view', 'permissions.manage'
       )))
;
