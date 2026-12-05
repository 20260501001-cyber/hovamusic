<?php

namespace App\Enums;

enum TaxFormType: string
{
    case ResidenceIndividual = 'residence_individual';
    case ResidenceCompany = 'residence_company';

    // Şirketin ABD'li olduğu varsayımıyla toplanan eski formlar. Yeni form
    // imzalanmaz; imzalanmış olanlar süreleri bitene kadar geçerli sayılır.
    case W8Ben = 'w8ben';
    case W8BenE = 'w8bene';

    public function label(): string
    {
        return __('finance.tax_forms.types.'.$this->value);
    }

    public function isCompany(): bool
    {
        return $this === self::ResidenceCompany || $this === self::W8BenE;
    }

    public function isLegacy(): bool
    {
        return $this === self::W8Ben || $this === self::W8BenE;
    }

    public function fileName(): string
    {
        return match ($this) {
            self::ResidenceIndividual, self::ResidenceCompany => 'Vergi-mukimligi-beyani',
            self::W8Ben => 'W-8BEN',
            self::W8BenE => 'W-8BEN-E',
        };
    }
}
