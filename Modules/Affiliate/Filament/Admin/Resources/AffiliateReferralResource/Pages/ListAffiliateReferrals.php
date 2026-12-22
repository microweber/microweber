<?php

namespace Modules\Affiliate\Filament\Admin\Resources\AffiliateReferralResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Affiliate\Filament\Admin\Resources\AffiliateReferralResource;

class ListAffiliateReferrals extends ListRecords
{
    protected static string $resource = AffiliateReferralResource::class;

    protected function getHeaderActions(): array
    {
        // Read-only log — no create action.
        return [];
    }
}
