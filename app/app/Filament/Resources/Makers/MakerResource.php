<?php

namespace App\Filament\Resources\Makers;

use App\Filament\Resources\Makers\Pages;
use App\Models\Maker;
use App\Services\Checker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** メーカー（仕入先）と売価の式・掛け率の区分（2026-12-01） */
class MakerResource extends Resource
{
    protected static ?string $model = Maker::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $modelLabel = 'メーカー';

    protected static ?string $pluralModelLabel = 'メーカーと売価の式';

    protected static ?string $navigationLabel = 'メーカーと売価の式';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('メーカー')->columns(3)->schema([
                TextInput::make('name')->label('メーカー名')->required(),
                TextInput::make('code')->label('記号')->required()->unique(ignoreRecord: true)
                    ->helperText('通販サイトの型番の頭に付ける記号（ABC-12345 の ABC）'),
                TextInput::make('supplier')->label('仕入先')->helperText('メーカーと別の問屋から仕入れるとき'),
                TextInput::make('prefixes')->label('型番の頭の記号（複数）')->columnSpanFull()
                    ->helperText('通販サイトの型番の頭の記号が複数あるとき、カンマで並べる（例: AB,AB15,AB16,CD）。空なら上の記号だけ'),
            ]),
            Section::make('売価の式')->columns(3)->schema([
                Select::make('list_tax')->label('価格表の定価')->options(['excl' => '税抜', 'incl' => '税込'])->default('excl')->required(),
                TextInput::make('mult')->label('仕切に掛ける数')->numeric()->default(1.2)->required()->helperText('売価（税抜）= 仕切 × この数 ＋ 足す額'),
                TextInput::make('add_amount')->label('足す額（円）')->numeric()->default(0)->required(),
                Select::make('rounding')->label('丸め方')->options(['round' => '四捨五入', 'floor' => '切り捨て', 'ceil' => '切り上げ'])->default('round'),
                Select::make('round_unit')->label('丸める桁')->options([1 => '1円', 10 => '10円', 100 => '100円', 1000 => '1,000円'])->default(1)->helperText('100円なら、売価を100円単位に丸める'),
                TextInput::make('default_rate')->label('区分の無い品の掛け率')->numeric()->helperText('0.6 のように書く'),
                Toggle::make('hide_list_when_over')->label('売価（税込）が定価以上なら定価を出さない')->default(true),
            ]),
            Section::make('点検の決まり')->columns(3)->schema([
                TextInput::make('tolerance')->label('式からのずれ（割合）')->numeric()->default(0.02)->helperText('0.02 = 2% 以上安ければ知らせる'),
                Toggle::make('flag_above')->label('式より高い売価も知らせる')->default(false)->helperText('既定は安すぎるものだけ'),
                TextInput::make('min_list')->label('載せる品の定価の下限（円）')->numeric()->default(0)->helperText('未掲載の品を載せる案は、定価がこの額以上だけ'),
                TextInput::make('ship_cost')->label('送料（円・1件）')->numeric()->default(1500)->helperText('利益の計算に使う'),
                TextInput::make('min_margin')->label('利益率の下限')->numeric()->default(0.06)->helperText('他店に合わせて下げるときの下限。0.06 = 6%'),
            ]),
            Section::make('掛け率の区分')->description('価格表の「仕切区分」などの記号と掛け率')->schema([
                Repeater::make('rateClasses')->label('掛け率の区分')->hiddenLabel()->relationship()->columns(3)->defaultItems(0)->addActionLabel('区分を足す')
                    ->schema([
                        TextInput::make('code')->label('区分')->required(),
                        TextInput::make('rate')->label('掛け率')->numeric()->required()->helperText('0.58 のように書く'),
                        TextInput::make('note')->label('メモ'),
                    ]),
            ]),
            Textarea::make('note')->label('メモ')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('メーカー')->weight('bold')->searchable(),
                TextColumn::make('code')->label('記号')->badge(),
                TextColumn::make('formula')->label('売価の式')->state(fn (Maker $r) => $r->formulaText())->wrap(),
                TextColumn::make('rate_classes_count')->label('区分')->counts('rateClasses'),
                TextColumn::make('current')->label('価格表')->state(fn (Maker $r) => $r->priceLists()->orderBy('effective_on')->orderBy('id')->get()
                    ->map(fn ($l) => $l->title.'（'.number_format($l->item_count).'行）')->implode(' ＋ ') ?: '—')
                    ->description(fn (Maker $r) => ($n = count($r->currentItems())) ? '合わせて '.number_format($n).' 品番' : null)->wrap(),
                TextColumn::make('listings_count')->label('掲載')->counts('listings')->numeric(),
            ])
            ->recordActions([
                Action::make('check')->label('点検する')->icon('heroicon-o-magnifying-glass-circle')
                    ->schema([TextInput::make('min_list')->label('未掲載の品は、定価がこの額以上だけ（空ならメーカーの設定）')->numeric()])
                    ->action(function (Maker $record, array $data) {
                        $r = Checker::run($record, (int) ($data['min_list'] ?? 0));
                        if (isset($r['error'])) {
                            Notification::make()->title($r['error'])->danger()->send();
                            return;
                        }
                        $kinds = \App\Models\Proposal::KINDS;
                        $body = $r['proposals'] ? implode('・', array_map(fn ($k, $n) => ($kinds[$k] ?? $k).' '.$n, array_keys($r['proposals']), $r['proposals'])) : '直すところはありませんでした';
                        Notification::make()->title($record->name.' を点検しました')->body($body)->success()->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMakers::route('/'),
            'create' => Pages\CreateMaker::route('/create'),
            'edit' => Pages\EditMaker::route('/{record}/edit'),
        ];
    }
}
