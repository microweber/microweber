<?php

namespace Modules\Affiliate\Filament\Customer\Pages;

use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Modules\Affiliate\Models\AffiliateReferral;
use Modules\Affiliate\Services\AffiliateManager;

/**
 * Customer "use part": the affiliate's own dashboard. Shows their shareable
 * referral link, headline stats (referred today / total / converted to paid)
 * and the list of users they have referred. Lives in the `profile` panel, so
 * any authenticated user can open it.
 */
class AffiliateDashboard extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-gift';
    protected string $view = 'modules.affiliate::filament.customer.pages.affiliate-dashboard';
    protected static ?int $navigationSort = 30;

    /** @var array<int> cached ids of referred users who are paying subscribers */
    protected ?array $paidUserIds = null;

    public function getTitle(): string
    {
        return __('Affiliate Program');
    }

    public static function getNavigationLabel(): string
    {
        return __('Affiliate Program');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Affiliate');
    }

    protected function manager(): AffiliateManager
    {
        return app(AffiliateManager::class);
    }

    public function getAffiliateLink(): string
    {
        return $this->manager()->linkFor((int) Auth::id());
    }

    protected function baseQuery()
    {
        return AffiliateReferral::query()->where('affiliate_user_id', (int) Auth::id());
    }

    /** @return array<int> */
    protected function paidUserIds(): array
    {
        if ($this->paidUserIds === null) {
            $referredIds = $this->baseQuery()->pluck('referred_user_id')->all();
            $this->paidUserIds = $this->manager()->paidUserIds($referredIds);
        }

        return $this->paidUserIds;
    }

    /** @return array{total:int, today:int, paid:int} */
    public function getStats(): array
    {
        return [
            'total' => (int) $this->baseQuery()->count(),
            'today' => (int) $this->baseQuery()->whereDate('created_at', today())->count(),
            'paid' => count($this->paidUserIds()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('People you referred'))
            ->query($this->baseQuery())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('referred_user_masked_email')
                    ->label(__('User')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (AffiliateReferral $r) => in_array((int) $r->referred_user_id, $this->paidUserIds(), true)
                        ? __('Paid')
                        : __('Free'))
                    ->color(fn (string $state) => $state === __('Paid') ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->label(__('Joined'))
                    ->since()
                    ->sortable(),
            ])
            ->emptyStateHeading(__('No referrals yet'))
            ->emptyStateDescription(__('Share your affiliate link and the people who sign up through it will appear here.'))
            ->emptyStateIcon('heroicon-o-gift');
    }
}
