<?php

namespace App\Filament\Resources\Proposals;

use App\Filament\Resources\Proposals\Pages;
use App\Models\Proposal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * 値付けの案（2026-12-01）。点検と AI は下書きしか作れない。人が承認・見送りを決め、承認したものだけを書き出す。
 */
class ProposalResource extends Resource
{
    protected static ?string $model = Proposal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $modelLabel = '値付けの案';

    protected static ?string $pluralModelLabel = '値付けの案';

    protected static ?string $navigationLabel = '値付けの案';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $n = Proposal::where('status', 'draft')->count();
        return $n ? number_format($n) : null;
    }

    public static function decide(Proposal $p, string $status): void
    {
        $p->forceFill(['status' => $status, 'decided_by' => auth()->user()?->email, 'decided_at' => now()])->save();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => Proposal::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['draft' => 'warning', 'approved' => 'success', 'rejected' => 'gray', 'exported' => 'info'][$state] ?? null),
                TextColumn::make('kind')->label('案')->badge()->formatStateUsing(fn ($state) => Proposal::SHORT[$state] ?? $state)->tooltip(fn (Proposal $r) => Proposal::KINDS[$r->kind] ?? null),
                TextColumn::make('code')->label('品番')->searchable()->copyable(),
                TextColumn::make('name')->label('品名・理由')->searchable()->wrap()->lineClamp(2)
                    ->description(fn (Proposal $r) => mb_strimwidth((string) $r->reason, 0, 140, '…'))->extraAttributes(['style' => 'min-width:22rem']),
                TextColumn::make('current_price')->label('いまの売価')->numeric()->placeholder('—'),
                TextColumn::make('proposed_price')->label('案の売価')->numeric()->weight('bold')->placeholder('—')->sortable(),
                TextColumn::make('list_price')->label('定価')->numeric()->placeholder('—')->sortable(),
                IconColumn::make('hide_list')->label('定価を出さない')->boolean()->trueColor('warning'),
                TextColumn::make('maker.name')->label('メーカー')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_by')->label('出した人')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('状態')->options(Proposal::STATUSES)->default('draft'),
                SelectFilter::make('kind')->label('案')->options(Proposal::KINDS),
                SelectFilter::make('maker_id')->label('メーカー')->relationship('maker', 'name'),
            ])
            ->defaultSort('id')
            ->recordActions([
                Action::make('approve')->label('承認')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Proposal $r) => $r->status === 'draft')
                    ->schema(fn (Proposal $record) => in_array($record->kind, Proposal::PRICED, true) ? [
                        TextInput::make('proposed_price')->label('売価（税抜）')->integer()->minValue(1)->required()->live(onBlur: true)
                            ->default($record->proposed_price)
                            ->helperText(($min = $record->floorPrice()) !== null ? '利益率の下限の売価は '.number_format($min).'円（仕切・送料・利益率の下限から計算）' : '仕切が無いので、下限は計算できません')
                            ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                if ($record->belowFloor((int) $value) && ! $get('below_ok')) {
                                    $fail('利益率の下限（'.number_format($record->floorPrice()).'円）を下回ります。それでもこの値段にするときは、下の欄に印を付けてください');
                                }
                            }),
                        Checkbox::make('below_ok')->label('利益率の下限を下回ることを確かめた')
                            ->visible(fn (Get $get) => $record->belowFloor((int) $get('proposed_price'))),
                    ] : [])
                    ->action(function (Proposal $record, array $data) {
                        if (isset($data['proposed_price'])) {
                            $record->changePrice((int) $data['proposed_price']);
                            if ($record->belowFloor($record->proposed_price)) {
                                $record->reason .= '（利益率の下限 '.number_format($record->floorPrice()).'円 を下回ることを確かめて承認）';
                            }
                        }
                        self::decide($record, 'approved');
                    }),
                Action::make('reject')->label('見送り')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (Proposal $r) => $r->status === 'draft')->action(fn (Proposal $record) => self::decide($record, 'rejected')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_all')->label('まとめて承認')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                        ->action(function (Collection $records) {
                            // 下限を下回る案（メーカーの設定を変えたあとの古い下書きなど）は、まとめては承認しない
                            [$low, $ok] = $records->where('status', 'draft')->loadMissing('maker')->partition(fn (Proposal $p) => $p->belowFloor($p->proposed_price));
                            $ok->each(fn ($p) => self::decide($p, 'approved'));
                            $n = Notification::make()->title($ok->count().'件を承認しました');
                            ($low->isEmpty() ? $n->success() : $n->warning()->persistent()
                                ->body('利益率の下限を下回る '.$low->count().'件は下書きのままです。1件ずつ確かめてください: '.$low->take(5)->pluck('code')->implode('、').($low->count() > 5 ? ' ほか' : '')))->send();
                        }),
                    BulkAction::make('reject_all')->label('まとめて見送り')->icon('heroicon-o-x-mark')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->where('status', 'draft')->each(fn ($p) => self::decide($p, 'rejected'))),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProposals::route('/')];
    }
}
