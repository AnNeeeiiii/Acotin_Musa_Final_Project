-- ==========================================================================
-- employees_update.sql
-- Adds the new Employee Registration fields to an EXISTING employees table
-- without losing any data. Run it once:
--   phpMyAdmin > final_project_db > SQL tab > paste this > Go
--   (or Import > choose this file)
-- A fresh install doesn't need this: database.sql already has these columns.
-- Running it a second time fails with "Duplicate column name". That's harmless
-- and means the columns are already there.
-- ==========================================================================

USE final_project_db;

ALTER TABLE employees
    ADD COLUMN suffix                VARCHAR(10)   NULL                          AFTER last_name,
    ADD COLUMN nationality           VARCHAR(50)   NOT NULL DEFAULT 'Filipino'   AFTER birth_date,
    ADD COLUMN civil_status          VARCHAR(20)   NULL                          AFTER nationality,
    ADD COLUMN social_media          VARCHAR(20)   NOT NULL DEFAULT 'None'       AFTER email,
    ADD COLUMN social_media_id       VARCHAR(100)  NULL                          AFTER social_media,
    MODIFY COLUMN address            VARCHAR(400)  NOT NULL,
    ADD COLUMN address_line1         VARCHAR(120)  NULL                          AFTER address,
    ADD COLUMN address_line2         VARCHAR(80)   NULL                          AFTER address_line1,
    ADD COLUMN city                  VARCHAR(60)   NULL                          AFTER address_line2,
    ADD COLUMN province              VARCHAR(60)   NULL                          AFTER city,
    ADD COLUMN country               VARCHAR(60)   NOT NULL DEFAULT 'Philippines' AFTER province,
    ADD COLUMN zip_code              CHAR(4)       NULL                          AFTER country,
    ADD COLUMN qualified_dependents  VARCHAR(10)   NULL                          AFTER date_hired,
    ADD COLUMN employee_status       VARCHAR(20)   NULL                          AFTER qualified_dependents,
    ADD COLUMN pay_date              DATE          NULL                          AFTER employee_status,
    ADD COLUMN photo_path            VARCHAR(255)  NULL                          AFTER pay_date;
