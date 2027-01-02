<?php

namespace App\Support;

/**
 * Monthly salary structure worked out from the annual CTC. One place for the rules, used when
 * an employee is added or their CTC / PF / gender changes (the form shows the same figures live).
 *   Basic 50% of monthly CTC, HRA 50% of basic, special 10%, conveyance 10%, medical 5%.
 *   PF (when active): 1,800 employer + 1,800 employee.
 *   Professional tax: 200, or 0 for women earning under 25,000 a month (Maharashtra).
 */
class SalaryBreakup
{
    public const PF_EACH = 1800;
    public const PT = 200;
    public const PT_FREE_WOMEN_BELOW = 25000;

    public static function make(float $annualCtc, bool $pfActive, ?string $gender): array
    {
        $monthly = $annualCtc / 12;
        $basic = $monthly * 0.50;
        $pf = $pfActive ? self::PF_EACH : 0;
        $pt = ($monthly < self::PT_FREE_WOMEN_BELOW && strtolower((string) $gender) === 'female') ? 0 : self::PT;
        $deductions = $pf + $pf + $pt;

        return array_map(fn ($v) => round($v, 2), [
            'current_ctc' => $monthly,
            'monthly_basic' => $basic,
            'monthly_hra' => $basic * 0.50,
            'special_allowance' => $monthly * 0.10,
            'conveyance_allowance' => $monthly * 0.10,
            'medical_reimbursement' => $monthly * 0.05,
            'professional_tax' => $pt,
            'pf_employer' => $pf,
            'pf_employee' => $pf,
            'net_deductions' => $deductions,
            'net_salary' => $monthly - $deductions,
        ]);
    }
}
