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

    /** Short price suffix for the whole cycle: "/mo", "/yr", "/3 yrs". */
    public function suffix(): string
    {
        return match ($this) {
            self::Monthly => '/mo',
            self::Quarterly => '/3 mo',
            self::SemiAnnually => '/6 mo',
            self::Annually => '/yr',
            self::Biennially => '/2 yrs',
            self::Triennially => '/3 yrs',
        };
    }

    /** "billed monthly", "billed yearly", "billed every 3 years". */
    public function billed(): string
    {
        return match ($this) {
            self::Monthly => 'billed monthly',
            self::Quarterly => 'billed every 3 months',
            self::SemiAnnually => 'billed every 6 months',
            self::Annually => 'billed yearly',
            self::Biennially => 'billed every 2 years',
            self::Triennially => 'billed every 3 years',
        };
    }
    /** Units of the group's display basis ('month' or 'year') contained in this cycle. */
    public function units(string $per): float
    {
        return $per === 'year' ? $this->months() / 12 : $this->months();
    }
}
