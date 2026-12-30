<?php

namespace App\Filament\Resources\PriceLists\Pages;

use App\Filament\Resources\PriceLists\PriceListResource;
use App\Models\Maker;
use App\Services\PriceListImporter;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;

class ListPriceLists extends ListRecords
{
    protected static string $resource = PriceListResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('価格表を取り込む')->icon('heroicon-o-arrow-up-tray')->modalWidth('2xl')
                ->schema([
                    Select::make('maker_id')->label('メーカー')->options(Maker::orderBy('name')->pluck('name', 'id'))->required(),
                    FileUpload::make('file')->label('価格表（Excel .xlsx か CSV）')->disk('local')->directory('imports')
                        ->storeFileNamesIn('orig_name')->maxSize(config('kpricebook.demo') ? 2048 : 51200)->required(),   // 公開デモは 2MB まで
                    TextInput::make('title')->label('価格表の名前')->placeholder('2025年11月 新価格リスト'),
                    DatePicker::make('effective_on')->label('適用日')->default(now()),
                    TextInput::make('sheet')->label('シート（名前か番号）')->helperText('空なら、見出しが見つかったシートのうち、行がいちばん多いものを使います'),
                    Section::make('列の見出し（自動で見つからないときだけ）')->collapsed()->columns(3)->schema([
                        TextInput::make('col_code')->label('品番'), TextInput::make('col_name')->label('品名'),
                        TextInput::make('col_list')->label('定価'), TextInput::make('col_class')->label('区分'),
                        TextInput::make('col_rate')->label('掛け率'),
                    ]),
                ])
                ->action(function (array $data) {
                    $path = Storage::disk('local')->path($data['file']);
                    try {
                        $pl = PriceListImporter::import(Maker::findOrFail($data['maker_id']), $path, [
                            'sheet' => $data['sheet'] ?? null, 'title' => $data['title'] ?: null, 'effective_on' => $data['effective_on'] ?? null,
                            'orig_name' => $data['orig_name'] ?? basename($path),
                            'columns' => array_filter(['code' => $data['col_code'] ?? null, 'name' => $data['col_name'] ?? null,
                                'list' => $data['col_list'] ?? null, 'class' => $data['col_class'] ?? null, 'rate' => $data['col_rate'] ?? null]),
                        ]);
                    } catch (\Throwable $e) {
                        Notification::make()->title('取り込めませんでした')->body($e->getMessage())->danger()->persistent()->send();
                        return;
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                    Notification::make()->title(number_format($pl->item_count).'行を取り込みました')->body($pl->note)->success()->send();
                    $this->redirect(PriceListResource::getUrl('view', ['record' => $pl]));
                }),
        ];
    }
}
