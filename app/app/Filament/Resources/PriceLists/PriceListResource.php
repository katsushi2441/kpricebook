<?php

namespace App\Filament\Resources\PriceLists;

use App\Filament\Resources\PriceLists\Pages;
use App\Filament\Resources\PriceLists\RelationManagers\ItemsRelationManager;
use App\Models\PriceList;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** 取り込んだ価格表（2026-12-01） */
class PriceListResource extends Resource
{
    protected static ?string $model = PriceList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = '価格表';

    protected static ?string $pluralModelLabel = '価格表';

    protected static ?string $navigationLabel = '価格表';

    protected static ?int $navigationSort = 20;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('maker.name')->label('メーカー'),
            TextEntry::make('title')->label('価格表'),
            TextEntry::make('effective_on')->label('適用日')->date('Y-m-d'),
            TextEntry::make('item_count')->label('行')->numeric(),
            TextEntry::make('note')->label('見つけた列')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('maker.name')->label('メーカー')->weight('bold'),
                TextColumn::make('title')->label('価格表')->searchable()->wrap(),
                TextColumn::make('effective_on')->label('適用日')->date('Y-m-d')->sortable(),
                TextColumn::make('item_count')->label('行')->numeric(),
                TextColumn::make('created_at')->label('取り込んだ日')->dateTime('Y-m-d H:i'),
            ])
            ->filters([SelectFilter::make('maker_id')->label('メーカー')->relationship('maker', 'name')])
            ->defaultSort('id', 'desc')
            ->recordActions([ViewAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPriceLists::route('/'),
            'view' => Pages\ViewPriceList::route('/{record}'),
        ];
    }
}
