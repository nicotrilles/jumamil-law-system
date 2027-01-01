-- Jumamil Law System — 03 SAMPLE DEVELOPMENT DATA
-- Generated from the same schema definition as 02_ERD.md and 03_DATA_DICTIONARY.md.
-- Target: MySQL 8.x or MariaDB 10.4+ (XAMPP). Engine InnoDB, utf8mb4_unicode_ci.
--
-- DEVELOPMENT ONLY. All people, clients and documents are fictional.
-- Dev login password for every account below: DevPass#2026   (change/delete before any real use)
-- Files referenced by storage_location are in the sample_storage/private/ folder of this package.
-- Run AFTER 01 and 02. To re-run, drop the database `jumamil_law_restart` first (only if you have nothing to keep).
--
USE `jumamil_law_restart`;
SET time_zone = '+00:00';

INSERT INTO users (user_id, role_id, full_name, username, password_hash, account_status, must_change_password) VALUES
 (1, 2, 'Dev Attorney',        'attorney.dev', '$2y$10$.CJFbMJSKLHjvFvDauZbte1CAF4emmIYCACEDdnYe5B8qw/pEhetm', 'active',   0),
 (2, 1, 'Dev Staff One',       'staff1.dev',   '$2y$10$.CJFbMJSKLHjvFvDauZbte1CAF4emmIYCACEDdnYe5B8qw/pEhetm', 'active',   0),
 (3, 1, 'Dev Staff Two',       'staff2.dev',   '$2y$10$.CJFbMJSKLHjvFvDauZbte1CAF4emmIYCACEDdnYe5B8qw/pEhetm', 'active',   0),
 (4, 1, 'Dev Staff (Former)',  'former.dev',   '$2y$10$.CJFbMJSKLHjvFvDauZbte1CAF4emmIYCACEDdnYe5B8qw/pEhetm', 'inactive', 0);
INSERT INTO user_status_history (user_id, from_status, to_status, changed_by) VALUES
 (1,NULL,'active',1),(2,NULL,'active',1),(3,NULL,'active',1),(4,NULL,'active',1),(4,'active','inactive',1);

INSERT INTO document_types (document_type_id, type_name) VALUES (1,'Affidavit'),(2,'Deed of Absolute Sale'),(3,'Special Power of Attorney');
INSERT INTO request_types (request_type_id, type_name) VALUES (1,'Notarization'),(2,'Document Preparation');

INSERT INTO clients (client_id, full_name, contact_number, address, created_by) VALUES
 (1,'Juan Dela Cruz (sample)','0917-000-0001','Sample Street 1, Panabo City',2),
 (2,'Ana Reyes (sample)',     '0917-000-0002','Sample Street 2, Panabo City',2),
 (3,'Pedro Lim (sample)',     NULL,           NULL,                          2),
 (4,'Rosa Mendoza (sample)',  '0917-000-0004','Sample Street 4, Tagum City', 3),
 (5,'Carlo Ramos (sample)',   '0917-000-0005','Sample Street 5, Tagum City', 3);

INSERT INTO requests (request_id, request_type_id, request_date, remarks, request_status, created_by) VALUES
 (1,2,'2026-11-20','Open request with a draft and a submitted document','open',2),
 (2,1,'2026-11-24','Revision requested by the attorney','open',2),
 (3,1,'2026-11-10','Completed request with full history','completed',3),
 (4,2,'2026-11-18','Client withdrew','cancelled',2);
INSERT INTO request_clients (request_client_id, request_id, client_id, party_role, created_by) VALUES
 (1,1,1,'Principal',2),(2,1,2,NULL,2),(3,2,3,'Affiant',2),(4,3,4,'Seller',3),(5,3,5,'Buyer',3),(6,4,1,NULL,2);
INSERT INTO request_status_history (request_id, from_status, to_status, changed_by, reason) VALUES
 (1,NULL,'open',2,NULL),(2,NULL,'open',2,NULL),(3,NULL,'open',3,NULL),(3,'open','completed',3,'All required documents executed and archived'),
 (4,NULL,'open',2,NULL),(4,'open','cancelled',2,'Client withdrew the request');

INSERT INTO templates (template_id, template_name, document_type_id, category, template_status, created_by) VALUES
 (1,'Affidavit (sample)',1,'General','active',1),(2,'Special Power of Attorney (sample)',3,'General','active',1),(3,'Deed of Absolute Sale (sample)',2,'Property','active',1);
INSERT INTO template_versions (template_version_id, template_id, version_number, storage_location, file_format, checksum, file_size, change_note, uploaded_by) VALUES
 (1,1,1,'templates/affidavit/v1.html','html','ae5c087095d2b3384b2bcc3230157827e5d24e1807b4dfd13d465d8fe9ee764e',98,'Initial sample version',1),
 (2,2,1,'templates/spa/v1.html','html','f04460c4bd5030428757f0427f59041564fc103b46639a5922a7c30439edb4b4',110,'Initial sample version',1),
 (3,3,1,'templates/deed-of-sale/v1.html','html','08d9a90dcf68faec1aeceaa3f97a6246db9409a47956ffcc1beb2cb6239b8eb9',109,'Initial sample version',1);

INSERT INTO request_documents (request_document_id, request_id, document_type_id, template_version_id, completion_required, document_title, document_status, working_content, working_saved_by, working_saved_at, created_by) VALUES
 (1,1,1,1,1,'Affidavit of Juan Dela Cruz','draft','<h2>AFFIDAVIT</h2><p>I, Juan Dela Cruz (sample), do hereby state: (draft in progress)</p>',2,NOW(6),2),
 (2,1,3,2,1,'SPA - Juan to Ana','submitted_for_review','<h2>SPECIAL POWER OF ATTORNEY (SAMPLE)</h2><p>I, Juan Dela Cruz (sample), appoint Ana Reyes (sample) to process my permit.</p>',2,NOW(6),2),
 (3,2,1,1,1,'Affidavit of Loss - Pedro Lim','revision_required','<h2>AFFIDAVIT (SAMPLE)</h2><p>I, Pedro Lim (sample), state that my lost ID was ... (revised: added date and place of loss)</p>',2,NOW(6),2),
 (4,3,2,3,1,'Deed of Sale - Mendoza to Ramos','signed_executed','<h2>DEED OF ABSOLUTE SALE (SAMPLE)</h2><p>Rosa Mendoza (sample) sells to Carlo Ramos (sample) one lot for PHP 1,000,000 ...</p>',3,NOW(6),3),
 (5,4,1,1,1,'Affidavit - cancelled draft','cancelled',NULL,NULL,NULL,2);
INSERT INTO document_status_history (request_document_id, from_status, to_status, changed_by, note) VALUES
 (1,NULL,'draft',2,NULL),
 (2,NULL,'draft',2,NULL),(2,'draft','submitted_for_review',2,'Version 1 submitted'),
 (3,NULL,'draft',2,NULL),(3,'draft','submitted_for_review',2,'Version 1 submitted'),(3,'submitted_for_review','revision_required',1,'See review comments'),
 (4,NULL,'draft',3,NULL),(4,'draft','submitted_for_review',3,'Version 1 submitted'),(4,'submitted_for_review','approved_for_printing',1,NULL),
 (4,'approved_for_printing','awaiting_wet_ink_signature',3,'Printed for signing'),(4,'awaiting_wet_ink_signature','signed_executed',1,'Both signatories confirmed'),
 (5,NULL,'draft',2,NULL),(5,'draft','cancelled',2,'Request cancelled');

INSERT INTO document_versions (version_id, request_document_id, version_number, created_by) VALUES (1,2,1,2),(2,3,1,2),(3,4,1,3);
INSERT INTO version_files (version_file_id, version_id, storage_location, file_format, checksum, file_size) VALUES
 (1,1,'versions/doc-2/v1.html','html','766b211dc6c254377741bf2338e5fed80ee77f723bea1603213781da5373fb86',128),
 (2,2,'versions/doc-3/v1.html','html','a32571f7ee7fde6d4ce92a0c823f88947e60c6a2a48b653ee94d7fabfd5962ee',89),
 (3,3,'versions/doc-4/v1.html','html','c6951cbcd0f281ff38ad8f3a7d7996a49452f10d3456ff6a078c7c4773c8e0ca',129);
INSERT INTO document_reviews (version_id, reviewer_id, decision, comments) VALUES
 (2,1,'revision_required','Please state the date and place where the ID was lost.'),
 (3,1,'approved',NULL);

INSERT INTO document_signatories (document_signatory_id, request_id, request_document_id, request_client_id, signatory_name, capacity, is_required, created_by) VALUES
 (1,3,4,4,'Rosa Mendoza (sample)','Seller',1,3),(2,3,4,5,'Carlo Ramos (sample)','Buyer',1,3);
INSERT INTO document_prints (request_document_id, printed_version_id, printed_by, print_outcome, outcome_note) VALUES
 (4,3,3,'succeeded','Printed 3 copies');
INSERT INTO document_executions (request_document_id, document_signatory_id, actual_signed_date, confirmed_by) VALUES
 (4,1,'2026-11-12',1),(4,2,'2026-11-12',1);
INSERT INTO document_registrations (registration_id, request_document_id, official_document_number, register_book_number, register_page_number, register_series_year, recorded_by) VALUES
 (1,4,'1024','7','53','2026',3);
INSERT INTO registration_changes (registration_id, previous_document_number, previous_book_number, previous_page_number, previous_series_year, new_document_number, new_book_number, new_page_number, new_series_year, reason, instruction_note, changed_by) VALUES
 (1,'1024','7','52','2026','1024','7','53','2026','Page number typed incorrectly; physical register shows page 53','Verified against the physical Notarial Register',3);

INSERT INTO scanned_files (scanned_file_id, original_filename, storage_location, checksum, file_size, page_count, uploaded_by) VALUES
 (1,'scan-nov-12.pdf','scans/sample-scan-001.pdf','f02cbffba65ddcfb029b4f743115b516729cfe4eed43dea5810090e87c14a84d',886,2,3);
INSERT INTO archived_documents (archived_document_id, scanned_file_id, request_document_id, page_start, page_end, archive_status, created_by) VALUES (1,1,4,1,2,'active',3);
INSERT INTO archive_metadata (archive_metadata_id, archived_document_id, document_date, official_document_number, register_book_number, register_page_number, register_series_year, verification_status, verified_by, verified_at) VALUES
 (1,1,'2026-11-12','1024','7','53','2026','verified',1,NOW(6));

INSERT INTO activity_logs (user_id, activity_type, description, related_record_type, related_record_id) VALUES
 (2,'request.created','Request 1 created','requests',1),
 (2,'document.submitted','Document 2 submitted as version 1','request_documents',2),
 (1,'document.revision_required','Revision requested on document 3','request_documents',3),
 (1,'user.deactivated','Account former.dev deactivated','users',4),
 (3,'request.completed','Request 3 completed','requests',3);
