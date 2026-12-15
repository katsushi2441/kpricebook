<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Models\Listing;
use App\Models\PriceListItem;
use App\Services\Pricer;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** 価格表の行。式で出した売価と、掲載しているか（2026-12-01） */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = '価格表の行';

    public function table(Table $table): Table
    {
        $pricer = new Pricer($this->getOwnerRecord()->maker);
        $listed = Listing::where('maker_id', $this->getOwnerRecord()->maker_id)->pluck('price', 'code')->all();
        return $table
            ->recordTitleAttribute('code')
            ->columns([
                TextColumn::make('code')->label('品番')->searchable()->copyable(),
                TextColumn::make('name')->label('品名')->searchable()->wrap(),
                TextColumn::make('list_price')->label('定価')->numeric()->sortable(),
                TextColumn::make('rate_class')->label('区分'),
                TextColumn::make('rate')->label('掛け率'),
                TextColumn::make('cost')->label('仕切')->numeric()->sortable(),
                TextColumn::make('formula')->label('式の売価')->state(fn (PriceListItem $r) => $r->cost !== null ? number_format($pricer->price($r->cost)) : '—'),
                TextColumn::make('listed')->label('いまの売価')->state(fn (PriceListItem $r) => isset($listed[$r->alias ?: $r->code]) ? number_format((int) $listed[$r->alias ?: $r->code]) : '未掲載')
                    ->color(fn (PriceListItem $r) => isset($listed[$r->alias ?: $r->code]) ? null : 'warning'),
            ])
            ->filters([
                Filter::make('unlisted')->label('未掲載だけ')->query(fn (Builder $q) => $q->whereNotIn('code', array_keys($listed) ?: [''])
                    ->where(fn (Builder $w) => $w->whereNull('alias')->orWhere('alias', '')->orWhereNotIn('alias', array_keys($listed) ?: ['']))),
                Filter::make('no_cost')->label('仕切が出ない（区分の掛け率が無い）')->query(fn (Builder $q) => $q->whereNull('cost')),
            ])
            ->defaultSort('code');
    }
}
