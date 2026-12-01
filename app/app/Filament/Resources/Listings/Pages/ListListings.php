<?php

namespace App\Filament\Resources\Listings\Pages;

use App\Filament\Resources\Listings\ListingResource;
use App\Services\KvcartSync;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListListings extends ListRecords
{
    protected static string $resource = ListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('通販サイトから読み込む')->icon('heroicon-o-arrow-path')
                ->visible(fn () => config('kpricebook.kvcart_db') !== '')
                ->requiresConfirmation()->modalDescription('通販サイト（kvcart）の表示中の商品を、メーカーの記号で読み込みます。通販サイトには書き込みません。')
                ->action(function () {
                    try {
                        $r = KvcartSync::run();
                    } catch (\Throwable $e) {
                        Notification::make()->title('読み込めませんでした')->body($e->getMessage())->danger()->send();
                        return;
                    }
                    Notification::make()->title('読み込みました')->body(implode(' / ', array_map(fn ($m, $x) => "$m {$x['listings']}", array_keys($r), $r)) ?: '該当なし')->success()->send();
                }),
        ];
    }
}
