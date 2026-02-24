<?php

namespace App\Filament\Pages;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\CanUseDatabaseTransactions;
use Filament\Pages\Page;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Collection;

/**
 * @property-read Schema $form
 */
class PosPage extends Page
{
    use CanUseDatabaseTransactions;

    public ?array $data = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Penjualan';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationLabel = 'POS';

    protected static ?string $title = 'Point of Sale';

    protected static ?string $slug = 'pos';

    protected string $view = 'filament.pages.pos-page';

    public function mount(): void
    {
        $this->form->fill([
            'items' => [],
            'customer_id' => null,
            'discount' => 0,
            'total' => 0,
            'payment_method' => 'cash',
        ]);
    }

    public function processSale(): void
    {
        try {
            $this->beginDatabaseTransaction();

            $data = $this->form->getState();
            $items = $data['items'] ?? [];

            if (empty($items)) {
                Notification::make()
                    ->danger()
                    ->title('Keranjang kosong')
                    ->body('Tambahkan minimal satu produk untuk melakukan penjualan.')
                    ->send();
                return;
            }

            $total = 0;
            $saleItemsData = [];

            foreach ($items as $item) {
                $product = Product::find($item['product_id']);
                if (! $product) {
                    continue;
                }
                $qty = (int) ($item['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if ($product->stock_quantity < $qty) {
                    Notification::make()
                        ->danger()
                        ->title('Stok tidak mencukupi')
                        ->body("Stok {$product->name} hanya tersedia {$product->stock_quantity}.")
                        ->send();
                    $this->rollBackDatabaseTransaction();
                    return;
                }
                $unitPrice = (float) ($product->selling_price ?? 0);
                $subtotal = $unitPrice * $qty;
                $total += $subtotal;
                $saleItemsData[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ];
            }

            $discount = (float) ($data['discount'] ?? 0);
            $grandTotal = $total - $discount;

            $sale = Sale::create([
                'customer_id' => $data['customer_id'] ?? null,
                'user_id' => auth()->id(),
                'total' => $total,
                'discount' => $discount,
                'tax' => 0,
                'grand_total' => $grandTotal,
                'status' => 'completed',
                'payment_method' => $data['payment_method'] ?? 'cash',
            ]);

            foreach ($saleItemsData as $itemData) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $itemData['product']->id,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['unit_price'],
                    'subtotal' => $itemData['subtotal'],
                ]);

                $product = $itemData['product'];
                $product->decrement('stock_quantity', $itemData['quantity']);

                StockMovement::create([
                    'product_id' => $product->id,
                    'warehouse_id' => null,
                    'type' => StockMovement::TYPE_OUT,
                    'quantity' => $itemData['quantity'],
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'notes' => 'Penjualan POS',
                ]);
            }

            $this->commitDatabaseTransaction();

            $this->form->fill([
                'items' => [],
                'customer_id' => null,
                'discount' => 0,
                'payment_method' => 'cash',
            ]);

            Notification::make()
                ->success()
                ->title('Penjualan berhasil')
                ->body("Total: Rp " . number_format($grandTotal, 0, ',', '.'))
                ->send();
        } catch (Halt $exception) {
            $this->rollBackDatabaseTransaction();
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    protected function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('processSale')
            ->footer([
                Actions::make($this->getFormActions())
                    ->fullWidth(false)
                    ->key('form-actions'),
            ]);
    }

    protected function updateFormTotal(?callable $get = null, ?callable $set = null): void
    {
        $data = $this->data ?? [];
        $items = $data['items'] ?? [];
        $sum = 0;
        foreach (is_array($items) ? $items : [] as $item) {
            $item = is_array($item) ? $item : [];
            $subtotal = (float) ($item['subtotal'] ?? 0);
            if ($subtotal <= 0 && isset($item['unit_price'], $item['quantity'])) {
                $subtotal = (float) $item['unit_price'] * (int) $item['quantity'];
            }
            $sum += $subtotal;
        }
        $discount = (float) ($data['discount'] ?? 0);
        $total = max(0, $sum - $discount);
        $this->data['total'] = $total;
        if ($set !== null) {
            $set('total', $total);
        }
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('processSale')
                ->label('Proses Penjualan')
                ->submit('processSale')
                ->color('success'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(2)
                    ->schema([
                        Grid::make(1)
                            ->schema([
                                Repeater::make('items')
                                    ->label('Keranjang')
                                    ->schema([
                                        Select::make('product_id')
                                            ->label('Produk')
                                            ->options(
                                                Product::query()
                                                    ->orderBy('name')
                                                    ->get()
                                                    ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} ({$p->sku}) - Rp " . number_format((float) $p->selling_price, 0, ',', '.')])
                                            )
                                            ->searchable()
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                if ($state) {
                                                    $product = Product::find($state);
                                                    if ($product) {
                                                        $unitPrice = (float) $product->selling_price;
                                                        $quantity = (int) ($get('quantity') ?: 1);
                                                        $set('unit_price', $unitPrice);
                                                        $set('quantity', $quantity ?: 1);
                                                        $set('subtotal', $unitPrice * ($quantity ?: 1));
                                                        $this->updateFormTotal($get, $set);
                                                    }
                                                }
                                            }),
                                        TextInput::make('unit_price')
                                            ->label('Harga (Rp)')
                                            ->numeric()
                                            ->default(0)
                                            ->disabled()
                                            ->dehydrated(),
                                        TextInput::make('quantity')
                                            ->label('Qty')
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                $unitPrice = (float) ($get('unit_price') ?: 0);
                                                $qty = (int) ($state ?: 1);
                                                $set('subtotal', $unitPrice * max(1, $qty));
                                                $this->updateFormTotal($get, $set);
                                            }),
                                        TextInput::make('subtotal')
                                            ->label('Subtotal (Rp)')
                                            ->numeric()
                                            ->default(0)
                                            ->disabled()
                                            ->dehydrated(),
                                    ])
                                    ->columns(4)
                                    ->defaultItems(0)
                                    ->addActionLabel('Tambah Produk')
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                        $this->updateFormTotal($get, $set);
                                    }),
                                TextInput::make('discount')
                                    ->label('Diskon (Rp)')
                                    ->numeric()
                                    ->default(0)
                                    ->minValue(0)
                                    ->live()
                                    ->afterStateUpdated(fn ($state, callable $set, callable $get) => $this->updateFormTotal($get, $set)),
                                TextInput::make('total')
                                    ->label('Total (Rp)')
                                    ->numeric()
                                    ->default(0)
                                    ->disabled()
                                    ->prefix('Rp')
                                    ->formatStateUsing(fn ($state) => is_numeric($state) ? number_format((float) $state, 0, ',', '.') : '0'),
                                Select::make('payment_method')
                                    ->label('Metode Pembayaran')
                                    ->options([
                                        'cash' => 'Tunai',
                                        'transfer' => 'Transfer',
                                        'card' => 'Kartu',
                                        'credit' => 'Cicil',
                                        'other' => 'Lainnya',
                                    ])
                                    ->default('cash'),
                            ])
                            ->columnSpan(1),
                        Grid::make(1)
                            ->schema([
                                Select::make('customer_id')
                                    ->label('Pelanggan (opsional)')
                                    ->options(Customer::query()->orderBy('name')->pluck('name', 'id'))
                                    ->searchable()
                                    ->preload(),
                            ])
                            ->columnSpan(1),
                    ]),
            ]);
    }
}
