-- Jumamil Law System — 02 Required reference data
-- Generated from the same schema definition as 02_ERD.md and 03_DATA_DICTIONARY.md.
-- Target: MySQL 8.x or MariaDB 10.4+ (XAMPP). Engine InnoDB, utf8mb4_unicode_ci.
--
-- Only the two application roles. Permissions and role-permission links are
-- created together with the login module (Phase Two), not guessed here.
--
USE `jumamil_law_restart`;
INSERT INTO roles (role_id, role_name, description) VALUES
 (1, 'Office Staff', 'Prepares documents, manages clients and requests, records registration and archives.'),
 (2, 'Managing Attorney', 'Reviews and approves documents, confirms signing, manages templates and accounts.');
