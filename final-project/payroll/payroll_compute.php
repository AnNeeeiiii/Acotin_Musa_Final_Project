<?php
/**
 * payroll/payroll_compute.php
 * The payroll formulas, in one place. payroll.php uses computePayroll() when
 * saving or updating, and its JavaScript repeats the same steps for the
 * Gross Income / Net Income buttons.
 *
 * One payroll = one semi-monthly cut-off (2 cut-offs a month). The government
 * contributions are monthly, so the cut-off's gross income x 2 is used as the
 * monthly pay, and each monthly employee share is split in half.
 *
 * 2025 Philippine rates used (employee share only):
 *  - SSS:        5% of the Monthly Salary Credit (MSC). MSC = monthly pay rounded
 *                to the nearest ₱500, from ₱5,000 to ₱35,000 (₱250 to ₱1,750 a month).
 *  - PhilHealth: 2.5% of monthly pay (half of the 5% premium), counted from
 *                ₱10,000 to ₱100,000 (₱250 to ₱2,500 a month).
 *  - Pag-IBIG:   2% of monthly pay (1% if ₱1,500 or less), counted up to
 *                ₱10,000 (at most ₱200 a month).
 *  - Income tax: BIR semi-monthly withholding table (TRAIN law, 2023 onwards),
 *                on gross income minus the three contributions above.
 * No contributions are taken when the gross income is 0.
 */

const OVERTIME_RATE      = 1.25;   // overtime pays 125% of the basic hourly rate
const CUTOFFS_PER_MONTH  = 2;      // semi-monthly payroll

// Rounds to centavos (half a centavo rounds up). Written with the exact same
// steps as round2() in payroll.php's JavaScript, so the page and the server
// always get the same centavo.
function round2($value)
{
    return floor(($value + PHP_FLOAT_EPSILON) * 100 + 0.5) / 100;
}

// SSS employee share for one month
function sssMonthly($monthlyPay)
{
    if ($monthlyPay <= 0) {
        return 0.0;
    }
    $msc = 500 * floor(($monthlyPay + 250) / 500);   // nearest ₱500 bracket
    $msc = min(max($msc, 5000), 35000);
    return $msc * 0.05;
}

// PhilHealth employee share for one month
function philhealthMonthly($monthlyPay)
{
    if ($monthlyPay <= 0) {
        return 0.0;
    }
    $base = min(max($monthlyPay, 10000), 100000);
    return $base * 0.025;
}

// Pag-IBIG employee share for one month
function pagibigMonthly($monthlyPay)
{
    if ($monthlyPay <= 0) {
        return 0.0;
    }
    $rate = $monthlyPay <= 1500 ? 0.01 : 0.02;
    return min($monthlyPay, 10000) * $rate;
}

// BIR semi-monthly withholding tax table (2023 onwards)
function incomeTaxSemiMonthly($taxable)
{
    $table = [
        // over this amount => [base tax, rate on the excess]
        [333333, 91770.70, 0.35],
        [83333,  16770.70, 0.30],
        [33333,  4270.70,  0.25],
        [16667,  937.50,   0.20],
        [10417,  0.00,     0.15],
    ];
    foreach ($table as [$over, $base, $rate]) {
        if ($taxable > $over) {
            return $base + ($taxable - $over) * $rate;
        }
    }
    return 0.0;   // ₱10,417 and below: no tax
}

/**
 * Computes the whole payroll from the typed-in numbers.
 * $in keys: rate_per_hour, hours_worked, overtime_hours, honorarium_rate,
 * honorarium_hours, other_rate, other_hours, and the six other deductions.
 * Returns every computed amount, rounded to centavos.
 */
function computePayroll(array $in)
{
    $rate = (float) $in['rate_per_hour'];

    $out = [];
    $out['basic_income']      = round2($rate * $in['hours_worked']);
    $out['overtime_pay']      = round2($rate * OVERTIME_RATE * $in['overtime_hours']);
    $out['honorarium_income'] = round2($in['honorarium_rate'] * $in['honorarium_hours']);
    $out['other_income']      = round2($in['other_rate'] * $in['other_hours']);
    $out['gross_pay']         = round2($out['basic_income'] + $out['overtime_pay']
                                     + $out['honorarium_income'] + $out['other_income']);

    $monthly = $out['gross_pay'] * CUTOFFS_PER_MONTH;
    $out['sss_deduction']        = round2(sssMonthly($monthly) / CUTOFFS_PER_MONTH);
    $out['philhealth_deduction'] = round2(philhealthMonthly($monthly) / CUTOFFS_PER_MONTH);
    $out['pagibig_deduction']    = round2(pagibigMonthly($monthly) / CUTOFFS_PER_MONTH);

    $contributions = $out['sss_deduction'] + $out['philhealth_deduction'] + $out['pagibig_deduction'];
    $out['income_tax'] = round2(incomeTaxSemiMonthly(max($out['gross_pay'] - $contributions, 0)));

    $otherDeductions = $in['sss_loan'] + $in['pagibig_loan'] + $in['faculty_savings_deposit']
                     + $in['faculty_savings_loan'] + $in['salary_loan'] + $in['other_loans'];

    $out['total_deductions'] = round2($contributions + $out['income_tax'] + $otherDeductions);
    $out['net_pay']          = round2($out['gross_pay'] - $out['total_deductions']);

    return $out;
}
