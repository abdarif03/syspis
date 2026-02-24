<?php

namespace App\Filament\Resources\Sales\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SaleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('customer_id')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload(),
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->default(fn () => auth()->id())
                    ->required(),
                TextInput::make('total')
                    ->numeric()
                    ->default(0)
                    ->prefix('Rp')
                    ->disabled(),
                TextInput::make('discount')
                    ->numeric()
                    ->default(0)
                    ->prefix('Rp'),
                TextInput::make('tax')
                    ->numeric()
                    ->default(0)
                    ->prefix('Rp')
                    ->disabled(),
                TextInput::make('grand_total')
                    ->numeric()
                    ->default(0)
                    ->prefix('Rp')
                    ->disabled(),
                Select::make('status')
                    ->options([
                        'completed' => 'Selesai',
                        'pending' => 'Pending',
                        'cancelled' => 'Dibatalkan',
                    ])
                    ->default('completed'),
                Select::make('payment_method')
                    ->options([
                        'cash' => 'Tunai',
                        'transfer' => 'Transfer',
                        'card' => 'Kartu',
                        'other' => 'Lainnya',
                    ]),
            ]);
    }
}
