<?php

namespace App\Filament\Resources\Listings;

use App\Filament\Resources\Listings\Pages;
use App\Models\Listing;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** 自社で売っている商品（通販サイトの掲載）（2026-12-01） */
class ListingResource extends Resource
{
    protected static ?string $model = Listing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $modelLabel = '掲載';

    protected static ?string $pluralModelLabel = '掲載している商品';

    protected static ?string $navigationLabel = '掲載している商品';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label('品番')->disabled(),
            TextInput::make('name')->label('品名')->disabled(),
            TextInput::make('benchmark_price')->label('他店の相場（税込）')->numeric(),
            TextInput::make('benchmark_note')->label('相場のメモ'),
            Toggle::make('locked')->label('売価を式に戻さない（固定）')->helperText('他店に合わせて下げた商品など。点検で「売価を式に合わせる」を出さない'),
            TextInput::make('lock_note')->label('固定の理由'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('maker.name')->label('メーカー')->toggleable(),
                TextColumn::make('code')->label('品番')->searchable()->copyable(),
                TextColumn::make('name')->label('品名')->searchable()->wrap()->limit(60),
                TextColumn::make('price')->label('売価（税抜）')->numeric()->sortable(),
                TextColumn::make('list_price_shown')->label('表示の定価')->numeric()->placeholder('出していない'),
                TextColumn::make('benchmark_price')->label('他店の相場')->numeric()->placeholder('—')->sortable(),
                IconColumn::make('locked')->label('固定')->boolean(),
                TextColumn::make('store_ref')->label('商品番号')->url(fn (Listing $r) => $r->url, true)->color('primary'),
                TextColumn::make('synced_at')->label('読み込んだ日')->dateTime('m-d H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('maker_id')->label('メーカー')->relationship('maker', 'name'),
                TernaryFilter::make('locked')->label('固定'),
                TernaryFilter::make('benchmark_price')->label('相場あり')->nullable(),
            ])
            ->defaultSort('code')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListListings::route('/'),
            'edit' => Pages\EditListing::route('/{record}/edit'),
        ];
    }
}
