<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'История';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Когда')->dateTime('d.m.Y H:i'),
                Tables\Columns\TextColumn::make('actor')->label('Кто')->badge()
                    ->formatStateUsing(fn (string $state) => ['buyer' => 'Покупатель', 'manager' => 'Менеджер', 'system' => 'Система'][$state] ?? $state)
                    ->color(fn (string $state) => ['buyer' => 'warning', 'manager' => 'info'][$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('title')->label('Событие')->wrap(),
            ]);
    }
}
