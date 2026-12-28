<?php

namespace App\Filament\Resources;

use App\Enums\LiveReplayOrderStatus;
use App\Enums\LiveReplayPaymentMethod;
use App\Filament\Resources\LiveReplayOrderResource\Pages;
use App\Models\LiveReplayOrder;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class LiveReplayOrderResource extends Resource
{
    protected static ?string $model = LiveReplayOrder::class;

    protected static ?string $navigationGroup = '直播录播管理';

    protected static ?string $modelLabel = '录播订单';

    protected static ?string $pluralModelLabel = '录播订单';

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('order_no')
                    ->label('订单号')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->size('xs'),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('购买用户')
                    ->formatStateUsing(function ($state, LiveReplayOrder $record): string {
                        $user = $record->user;
                        if (!$user) {
                            return "User #{$record->user_id}";
                        }

                        return ($user->nickname ?: $user->name) . " (ID:{$user->id})";
                    })
                    ->searchable(),

                Tables\Columns\TextColumn::make('liveReplay.title')
                    ->label('直播录播')
                    ->limit(28)
                    ->searchable(),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('支付方式')
                    ->badge()
                    ->formatStateUsing(function ($state): string {
                        $enum = $state instanceof LiveReplayPaymentMethod
                            ? $state
                            : LiveReplayPaymentMethod::tryFrom((string) $state);

                        return $enum?->label() ?? (string) $state;
                    })
                    ->color(function ($state): string {
                        $enum = $state instanceof LiveReplayPaymentMethod
                            ? $state
                            : LiveReplayPaymentMethod::tryFrom((string) $state);

                        return $enum?->badgeColor() ?? 'gray';
                    }),

                Tables\Columns\TextColumn::make('amount')
                    ->label('应付（纸巾）')
                    ->formatStateUsing(fn ($state) => number_format(((int) $state) / 100, 2, '.', ''))
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('paid_amount')
                    ->label('实付（纸巾）')
                    ->formatStateUsing(fn ($state) => number_format(((int) $state) / 100, 2, '.', ''))
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(function ($state): string {
                        $enum = $state instanceof LiveReplayOrderStatus
                            ? $state
                            : LiveReplayOrderStatus::tryFrom((string) $state);

                        return $enum?->label() ?? (string) $state;
                    })
                    ->color(function ($state): string {
                        $enum = $state instanceof LiveReplayOrderStatus
                            ? $state
                            : LiveReplayOrderStatus::tryFrom((string) $state);

                        return $enum?->badgeColor() ?? 'gray';
                    }),

                Tables\Columns\TextColumn::make('paid_at')
                    ->label('支付时间')
                    ->dateTime('Y-m-d H:i:s')
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('订单状态')
                    ->options(collect(LiveReplayOrderStatus::cases())
                        ->mapWithKeys(fn (LiveReplayOrderStatus $case) => [$case->value => $case->label()])
                        ->all()),
                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('支付方式')
                    ->options(collect(LiveReplayPaymentMethod::cases())
                        ->mapWithKeys(fn (LiveReplayPaymentMethod $case) => [$case->value => $case->label()])
                        ->all()),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLiveReplayOrders::route('/'),
        ];
    }
}
