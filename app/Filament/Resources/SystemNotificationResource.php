<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SystemNotificationResource\Pages;
use App\Jobs\DispatchSystemNotificationJob;
use App\Models\SystemNotification;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SystemNotificationResource extends Resource
{
    protected static ?string $model = SystemNotification::class;

    protected static ?string $navigationGroup = '消息与通知';

    protected static ?string $modelLabel = '系统通知';

    protected static ?string $pluralModelLabel = '系统通知';

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?int $navigationSort = 1;

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('通知内容')
                    ->description('发布后将通过异步队列推送到目标用户的站内通知中心（无需长连接，用户打开或刷新页面即刻看到角标）。')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('通知标题')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('例如：平台新增主播直播录播频道')
                            ->columnSpanFull(),

                        Forms\Components\Select::make('category')
                            ->label('通知分类')
                            ->options(fn () => SystemNotification::categoryOptions())
                            ->default(SystemNotification::CATEGORY_SYSTEM)
                            ->required()
                            ->native(false),

                        Forms\Components\Select::make('level')
                            ->label('提示级别')
                            ->options(fn () => SystemNotification::levelOptions())
                            ->default(SystemNotification::LEVEL_INFO)
                            ->required()
                            ->native(false),

                        Forms\Components\Textarea::make('content')
                            ->label('通知正文')
                            ->required()
                            ->rows(5)
                            ->maxLength(2000)
                            ->placeholder('请输入通知详细内容...')
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('接收范围与跳转链接')
                    ->schema([
                        Forms\Components\Radio::make('target_type')
                            ->label('发送对象')
                            ->options([
                                SystemNotification::TARGET_ALL => '全部注册用户',
                                SystemNotification::TARGET_SELECTED => '指定用户',
                            ])
                            ->default(SystemNotification::TARGET_ALL)
                            ->required()
                            ->inline()
                            ->live()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('target_user_ids')
                            ->label('选择接收用户')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(function (string $search): array {
                                return User::query()
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('nickname', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%")
                                    ->limit(30)
                                    ->get(['id', 'name', 'nickname', 'email'])
                                    ->mapWithKeys(fn (User $user) => [
                                        $user->id => ($user->nickname ?: $user->name) . " (ID:{$user->id} / {$user->email})",
                                    ])
                                    ->all();
                            })
                            ->getOptionLabelsUsing(function (array $values): array {
                                return User::query()
                                    ->whereIn('id', $values)
                                    ->get(['id', 'name', 'nickname', 'email'])
                                    ->mapWithKeys(fn (User $user) => [
                                        $user->id => ($user->nickname ?: $user->name) . " (ID:{$user->id})",
                                    ])
                                    ->all();
                            })
                            ->visible(fn (Forms\Get $get) => $get('target_type') === SystemNotification::TARGET_SELECTED)
                            ->required(fn (Forms\Get $get) => $get('target_type') === SystemNotification::TARGET_SELECTED)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('action_url')
                            ->label('跳转链接（可选）')
                            ->placeholder('例如：/live-replays 或 https://example.com')
                            ->maxLength(500),

                        Forms\Components\TextInput::make('action_label')
                            ->label('跳转按钮文案（可选）')
                            ->placeholder('例如：立即查看')
                            ->maxLength(40),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('标题')
                    ->searchable()
                    ->limit(36)
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('category')
                    ->label('分类')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => SystemNotification::categoryOptions()[$state ?? ''] ?? (string) $state)
                    ->color(fn (?string $state) => match ($state) {
                        SystemNotification::CATEGORY_FEATURE => 'info',
                        SystemNotification::CATEGORY_MAINTENANCE => 'warning',
                        SystemNotification::CATEGORY_ACTIVITY => 'success',
                        SystemNotification::CATEGORY_WARNING => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('level')
                    ->label('级别')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => SystemNotification::levelOptions()[$state ?? ''] ?? (string) $state)
                    ->color(fn (?string $state) => match ($state) {
                        SystemNotification::LEVEL_SUCCESS => 'success',
                        SystemNotification::LEVEL_WARNING => 'warning',
                        SystemNotification::LEVEL_DANGER => 'danger',
                        default => 'info',
                    }),

                Tables\Columns\TextColumn::make('target_type')
                    ->label('发送范围')
                    ->state(function (SystemNotification $record): string {
                        if ($record->target_type === SystemNotification::TARGET_ALL) {
                            return '全体用户';
                        }

                        $count = count((array) $record->target_user_ids);

                        return "指定 {$count} 人";
                    })
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        SystemNotification::STATUS_SENT => '已发送',
                        SystemNotification::STATUS_DISPATCHING => '发送中',
                        default => '草稿',
                    })
                    ->color(fn (?string $state) => match ($state) {
                        SystemNotification::STATUS_SENT => 'success',
                        SystemNotification::STATUS_DISPATCHING => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('recipients_count')
                    ->label('送达人数')
                    ->numeric()
                    ->sortable(),

                Tables\Columns\TextColumn::make('creator.name')
                    ->label('发布人')
                    ->placeholder('系统'),

                Tables\Columns\TextColumn::make('sent_at')
                    ->label('发送时间')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->label('分类')
                    ->options(fn () => SystemNotification::categoryOptions()),
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options([
                        SystemNotification::STATUS_SENT => '已发送',
                        SystemNotification::STATUS_DISPATCHING => '发送中',
                        SystemNotification::STATUS_DRAFT => '草稿',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('详情'),

                Tables\Actions\Action::make('resend')
                    ->label('重新发送')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading('重新派发该系统通知？')
                    ->modalDescription('仅建议在队列异常未完成投递时使用，重新发送会再次写入目标用户的通知收件箱。')
                    ->action(function (SystemNotification $record): void {
                        $record->update(['status' => SystemNotification::STATUS_DISPATCHING]);
                        DispatchSystemNotificationJob::dispatch($record->id);

                        Notification::make()
                            ->title('已重新加入发送队列')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('revoke')
                    ->label('撤回并删除')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('确认撤回并删除此系统通知？')
                    ->modalDescription('将同时清理所有用户收件箱中已投递的该条通知记录，操作不可恢复。')
                    ->action(function (SystemNotification $record): void {
                        $deletedCount = $record->revokeDeliveredNotifications();
                        $record->delete();

                        Notification::make()
                            ->title("已撤回并删除，共清理 {$deletedCount} 条用户通知")
                            ->warning()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSystemNotifications::route('/'),
            'create' => Pages\CreateSystemNotification::route('/create'),
            'view' => Pages\ViewSystemNotification::route('/{record}'),
        ];
    }
}
