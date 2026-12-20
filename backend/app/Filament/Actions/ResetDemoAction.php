<?php

namespace App\Filament\Actions;

use App\Filament\Resources\OrderResource;
use Database\Seeders\DemoSeeder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Вернуть демо-заявки в исходное состояние (как после первой установки).
 * Заявки пересоздаются, поэтому после сброса — переход к списку.
 */
class ResetDemoAction
{
    public static function make(): Action
    {
        return Action::make('resetDemo')
            ->label('Вернуть исходное состояние')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Вернуть исходное состояние?')
            ->modalDescription('Все 8 демо-заявок вернутся к исходным данным: статусы, позиции, счета, оплаты и история. Ссылки на кабинеты покупателя не изменятся, учётная запись менеджера останется.')
            ->modalSubmitActionLabel('Вернуть')
            ->action(function ($livewire) {
                app(DemoSeeder::class)->run();
                Notification::make()->title('Исходное состояние восстановлено')->success()->send();
                $livewire->redirect(OrderResource::getUrl('index'));
            });
    }
}
