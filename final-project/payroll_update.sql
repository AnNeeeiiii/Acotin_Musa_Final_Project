-- ==========================================================================
-- payroll_update.sql
-- Adds the new Payroll columns (income sections, income tax, other
-- deductions) to an EXISTING payroll table without losing any data.
-- Run it once:
--   phpMyAdmin > final_project_db > SQL tab > paste this > Go
--   (or Import > choose this file)
-- A fresh install doesn't need this: database.sql already has these columns.
-- Running it a second time fails with "Duplicate column name". That's harmless
-- and means the columns are already there.
-- ==========================================================================

USE final_project_db;

ALTER TABLE payroll
    ADD COLUMN basic_income             DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER hours_worked,
    ADD COLUMN overtime_pay             DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER overtime_hours,
    ADD COLUMN honorarium_rate          DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER overtime_pay,
    ADD COLUMN honorarium_hours         DECIMAL(6,2)  NOT NULL DEFAULT 0.00 AFTER honorarium_rate,
    ADD COLUMN honorarium_income        DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER honorarium_hours,
    ADD COLUMN other_rate               DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER honorarium_income,
    ADD COLUMN other_hours              DECIMAL(6,2)  NOT NULL DEFAULT 0.00 AFTER other_rate,
    ADD COLUMN other_income             DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER other_hours,
    ADD COLUMN income_tax               DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER pagibig_deduction,
    ADD COLUMN sss_loan                 DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER income_tax,
    ADD COLUMN pagibig_loan             DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER sss_loan,
    ADD COLUMN faculty_savings_deposit  DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER pagibig_loan,
    ADD COLUMN faculty_savings_loan     DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER faculty_savings_deposit,
    ADD COLUMN salary_loan              DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER faculty_savings_loan,
    ADD COLUMN other_loans              DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER salary_loan;

-- Fill in Basic Income and Overtime Pay for payrolls saved before this update,
-- using the same formula the page uses (overtime = 125% of the hourly rate).
-- Their gross pay, deductions and net pay are not changed.
UPDATE payroll
   SET basic_income = ROUND(rate_per_hour * hours_worked, 2),
       overtime_pay = ROUND(rate_per_hour * 1.25 * overtime_hours, 2)
 WHERE basic_income = 0 AND overtime_pay = 0;
