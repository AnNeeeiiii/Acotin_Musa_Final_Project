-- ==========================================================================
-- users_update.sql
-- Links user accounts to employees and adds a user status, without losing
-- any accounts. Run it once AFTER employees_update.sql:
--   phpMyAdmin > final_project_db > SQL tab > paste this > Go
--   (or Import > choose this file)
-- A fresh install doesn't need this: database.sql already has these columns.
-- Existing accounts (including admin) become Active with no employee number,
-- so everyone can still log in exactly as before.
-- Running it a second time fails with "Duplicate column name". That's harmless
-- and means the columns are already there.
-- ==========================================================================

USE final_project_db;

-- 1) The two new columns (the page needs these)
ALTER TABLE users
    ADD COLUMN employee_code VARCHAR(20) NULL                     AFTER id,
    ADD COLUMN user_status   VARCHAR(10) NOT NULL DEFAULT 'Active' AFTER role;

-- 2) One account per employee
ALTER TABLE users
    ADD UNIQUE KEY uq_users_employee (employee_code);

-- 3) employee_code must be an existing employee
ALTER TABLE users
    ADD CONSTRAINT fk_users_employee
        FOREIGN KEY (employee_code) REFERENCES employees (employee_code)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
