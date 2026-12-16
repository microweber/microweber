<?php

namespace Modules\SiteStats\Filament\Widgets;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Schema;
use Modules\SiteStats\Models\Sessions;
use Modules\SiteStats\Support\IpInfoResolver;

class RecentVisitorsWidget extends BaseWidget
{
    protected static ?string $heading = 'Recent Visitors';

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    protected int $defaultPaginationPageOption = 10;

    /**
     * On-demand IP geolocation: when the admin OPENS the Site Statistics page,
     * resolve the most-recent visitors' IPs via the Microweber ipinfo API and
     * cache them locally (stats_ip_info). Bounded to a small batch so the page
     * stays responsive; already-cached IPs cost nothing, so over a few opens
     * every recent visitor is enriched. This never touches the visit-collection
     * hot path, so normal stats tracking is not slowed. Any failure here must
     * not break the widget, so it's fully guarded.
     */
    public function mount(): void
    {
        try {
            if (! Schema::hasTable('stats_ip_info')) {
                return; // migration not run yet — nowhere to cache; skip quietly
            }
            $ips = $this->recentVisitorIps(15);
            if ($ips !== []) {
                (new IpInfoResolver())->resolveMany($ips, 15);
            }
        } catch (\Throwable $e) {
            // Non-fatal: the table still renders with whatever is already cached
            // (or the collection-time country from stats_geoip).
        }
    }

    public function table(Table $table): Table
    {
        // The on-demand ip-info table is a newer migration; degrade gracefully
        // (collection-time country only) on any DB where it isn't present yet,
        // so the widget never 500s a fresh/un-migrated install.
        $hasIpInfo = Schema::hasTable('stats_ip_info');

        $select = [
            'stats_sessions.*',
            'stats_browser_agents.browser',
            'stats_browser_agents.platform',
            'stats_geoip.country_code',
            'stats_geoip.country_name',
        ];
        if ($hasIpInfo) {
            // On-demand resolved, fuller location (city/region/country).
            $select[] = 'stats_ip_info.city as ip_city';
            $select[] = 'stats_ip_info.region_name as ip_region';
            $select[] = 'stats_ip_info.country_name as ip_country_name';
        }

        $query = Sessions::query()
            ->select($select)
            ->leftJoin('stats_browser_agents', 'stats_sessions.browser_id', '=', 'stats_browser_agents.id')
            ->leftJoin('stats_geoip', 'stats_sessions.geoip_id', '=', 'stats_geoip.id');
        if ($hasIpInfo) {
            $query->leftJoin('stats_ip_info', 'stats_sessions.user_ip', '=', 'stats_ip_info.ip');
        }
        $query->where('stats_sessions.updated_at', '>=', now()->subDays(7))
            ->orderByDesc('stats_sessions.updated_at');

        return $table
            ->striped()
            ->query($query)
            ->headerActions([
                // Explicit on-demand refresh: resolve any recent IPs not yet
                // cached (a larger batch than the auto-resolve on open).
                Action::make('refreshLocations')
                    ->label('Refresh locations')
                    ->icon('heroicon-o-map-pin')
                    ->visible($hasIpInfo)
                    ->action(function () {
                        $fetched = 0;
                        try {
                            $fetched = (new IpInfoResolver())->resolveMany($this->recentVisitorIps(200), 200);
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Could not resolve visitor locations')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title($fetched > 0
                                ? "Resolved {$fetched} new visitor location(s)"
                                : 'Visitor locations are already up to date')
                            ->success()
                            ->send();
                    }),
            ])
            ->columns([
                TextColumn::make('updated_at')
                    ->label('Last Seen')
                    ->dateTime('M j, H:i')
                    ->sortable(),

                TextColumn::make('user_ip')
                    ->label('IP')
                    ->placeholder('Unknown')
                    ->toggleable()
                    ->copyable(),

                TextColumn::make('ip_city')
                    ->label('City')
                    ->placeholder('Unknown')
                    ->formatStateUsing(fn ($state) => $state && strtolower((string) $state) !== 'unknown'
                        ? $state
                        : 'Unknown'),

                TextColumn::make('ip_region')
                    ->label('Region')
                    ->placeholder('--')
                    ->toggleable()
                    ->formatStateUsing(fn ($state) => $state && strtolower((string) $state) !== 'unknown'
                        ? $state
                        : '--'),

                TextColumn::make('country_name')
                    ->label('Country')
                    ->placeholder('Unknown')
                    // Prefer the on-demand resolved country; fall back to the
                    // collection-time stats_geoip country. Both store unresolved
                    // IPs as the literal 'unknown' string, so coerce to 'Unknown'.
                    ->getStateUsing(function ($record) {
                        $country = $record->ip_country_name ?: $record->country_name;

                        return $country && strtolower((string) $country) !== 'unknown'
                            ? $country
                            : 'Unknown';
                    }),

                TextColumn::make('browser')
                    ->label('Browser')
                    ->placeholder('Unknown')
                    // Unidentifiable agents (bots/scanners) parse to '0'/'';
                    // show those as 'Unknown' like the null path.
                    ->formatStateUsing(fn ($state) => $state && (string) $state !== '0'
                        ? $state
                        : 'Unknown'),

                TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->placeholder('Unknown')
                    ->formatStateUsing(fn ($state) => $state && (string) $state !== '0'
                        ? $state
                        : 'Unknown'),

                TextColumn::make('language')
                    ->label('Language')
                    ->placeholder('--')
                    // Older rows stored unknown language as '0'; show '--'.
                    ->formatStateUsing(fn ($state) => $state && (string) $state !== '0'
                        ? $state
                        : '--'),
            ])
            ->defaultSort('updated_at', 'desc')
            ->paginated([10, 25, 50]);
    }

    /**
     * Distinct, non-empty user IPs of the most recent visitors (last 7 days),
     * newest first, capped at $limit.
     *
     * @return array<int, string>
     */
    protected function recentVisitorIps(int $limit): array
    {
        return Sessions::query()
            ->whereNotNull('user_ip')
            ->where('user_ip', '!=', '')
            ->where('updated_at', '>=', now()->subDays(7))
            ->orderByDesc('updated_at')
            ->limit($limit * 4) // over-fetch, then de-dupe to distinct IPs
            ->pluck('user_ip')
            ->unique()
            ->take($limit)
            ->values()
            ->all();
    }
}
