<?php

namespace Modules\Affiliate\Filament\Admin\Resources;

use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use MicroweberPackages\FilamentRegistry\GlobalSearch\MicroweberGloballySearchable;
use Modules\Affiliate\Models\AffiliateReferral;

/**
 * Admin view of the referral log — read only. Each row is a registration that
 * was attributed to an affiliate; staff can see who referred whom and whether
 * the referred user has converted to a paying subscriber.
 */
class AffiliateReferralResource extends Resource
{
    use MicroweberGloballySearchable;

    protected static ?string $model = AffiliateReferral::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-gift';
    protected static string | \UnitEnum | null $navigationGroup = 'Users';
    protected static ?int $navigationSort = 40;
    protected static ?string $recordTitleAttribute = 'id';
    protected static string $description = 'Who referred whom through the affiliate program';

    public static function getNavigationLabel(): string
    {
        return __('Affiliate Referrals');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['affiliate_user_id', 'referred_user_id', 'source'];
    }

    public static function form(Schema $schema): Schema
    {
        // Read-only resource: no create/edit form.
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('affiliate.email')
                    ->label(__('Affiliate'))
                    ->description(fn (AffiliateReferral $r) => '#' . $r->affiliate_user_id)
                    ->searchable()
                    ->sortable(),

                TextColumn::make('referred_user_masked_email')
                    ->label(__('Referred user'))
                    ->description(fn (AffiliateReferral $r) => '#' . $r->referred_user_id),

                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge()
                    ->placeholder('—'),

                TextColumn::make('converted_at')
                    ->label(__('Converted'))
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn ($state) => $state ? __('Paid') : __('Free'))
                    ->default(null),

                TextColumn::make('created_at')
                    ->label(__('Referred on'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('converted')
                    ->label(__('Converted to paid'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Converted'))
                    ->falseLabel(__('Not converted'))
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('converted_at'),
                        false: fn (Builder $q) => $q->whereNull('converted_at'),
                        blank: fn (Builder $q) => $q,
                    ),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Referred' => $record->referred_user_masked_email,
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => AffiliateReferralResource\Pages\ListAffiliateReferrals::route('/'),
        ];
    }
}
