<?php

namespace App\Enums;

enum BillingCycle: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case SemiAnnually = 'semiannually';
    case Annually = 'annually';
    case Biennially = 'biennially';
    case Triennially = 'triennially';

    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::SemiAnnually => 6,
            self::Annually => 12,
            self::Biennially => 24,
            self::Triennially => 36,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Monthly => '1 month',
            self::Quarterly => '3 months',
            self::SemiAnnually => '6 months',
            self::Annually => '12 months',
            self::Biennially => '24 months',
            self::Triennially => '36 months',
        };
    }

    /** Units of the group's display basis ('month' or 'year') contained in this cycle. */
    public function units(string $per): float
    {
        return $per === 'year' ? $this->months() / 12 : $this->months();
    }
}
