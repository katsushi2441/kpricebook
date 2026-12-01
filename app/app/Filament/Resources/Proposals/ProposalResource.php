<?php

namespace App\Filament\Resources\Proposals;

use App\Filament\Resources\Proposals\Pages;
use App\Models\Proposal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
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
                    ->schema([TextInput::make('proposed_price')->label('売価（税抜）')->numeric()->default(fn (Proposal $r) => $r->proposed_price)])
                    ->action(function (Proposal $record, array $data) {
                        if (isset($data['proposed_price']) && $data['proposed_price'] !== '') {
                            $record->proposed_price = (int) $data['proposed_price'];
                        }
                        self::decide($record, 'approved');
                    }),
                Action::make('reject')->label('見送り')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (Proposal $r) => $r->status === 'draft')->action(fn (Proposal $record) => self::decide($record, 'rejected')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_all')->label('まとめて承認')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->where('status', 'draft')->each(fn ($p) => self::decide($p, 'approved'))),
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
