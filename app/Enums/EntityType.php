<?php

namespace App\Enums;

enum EntityType: string
{
    case Individual = 'individual';
    case Company = 'company';

    public function label(): string
    {
        return __('finance.entity_types.'.$this->value);
    }

    public function taxForm(): TaxFormType
    {
        return $this === self::Company ? TaxFormType::ResidenceCompany : TaxFormType::ResidenceIndividual;
    }

    /**
     * Para çekmede geçerli sayılan form türleri: güncel beyan ve eski W-8 formu.
     *
     * @return list<TaxFormType>
     */
    public function acceptedTaxForms(): array
    {
        return $this === self::Company
            ? [TaxFormType::ResidenceCompany, TaxFormType::W8BenE]
            : [TaxFormType::ResidenceIndividual, TaxFormType::W8Ben];
    }
}
