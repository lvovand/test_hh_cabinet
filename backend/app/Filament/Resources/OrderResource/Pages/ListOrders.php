<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Database\Seeders\DemoSeeder;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('reset')->label('Сбросить демо')->color('gray')->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->modalDescription('Все демо-заявки вернутся в исходные состояния. Ссылки на кабинеты не изменятся.')
                ->action(function () {
                    app(DemoSeeder::class)->run();
                    Notification::make()->title('Демо сброшено')->success()->send();
                }),
        ];
    }
}
