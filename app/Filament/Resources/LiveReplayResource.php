<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LiveReplayResource\Pages;
use App\Models\LiveReplay;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class LiveReplayResource extends Resource
{
    protected static ?string $model = LiveReplay::class;

    protected static ?string $navigationGroup = '直播录播管理';

    protected static ?string $modelLabel = '直播录播';

    protected static ?string $pluralModelLabel = '直播录播';

    protected static ?string $navigationIcon = 'heroicon-o-signal';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('基础信息')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('录播标题')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Forms\Set $set, Forms\Get $get): void {
                                if (blank($get('slug')) && filled($state)) {
                                    $slug = Str::slug($state);
                                    if ($slug !== '') {
                                        $set('slug', $slug);
                                    }
                                }
                            }),

                        Forms\Components\TextInput::make('slug')
                            ->label('URL Slug')
                            ->helperText('留空时保存自动生成')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('streamer_name')
                            ->label('主播昵称')
                            ->required()
                            ->maxLength(120),

                        Forms\Components\Select::make('platform')
                            ->label('直播平台')
                            ->options(fn () => config('live_replay.platforms', []))
                            ->searchable()
                            ->native(false),

                        Forms\Components\TextInput::make('streamer_avatar')
                            ->label('主播头像 URL / 路径')
                            ->placeholder('images/streamers/xxx.webp 或完整 https:// URL')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('cover_img')
                            ->label('列表封面图 URL / 路径')
                            ->placeholder('images/live-replays/cover.webp 或完整 https:// URL')
                            ->maxLength(255),

                        Forms\Components\Textarea::make('description')
                            ->label('录播简介')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('定价与规格')
                    ->schema([
                        Forms\Components\TextInput::make('price')
                            ->label('售价（纸巾 / 元，0 为免费）')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->default(0)
                            ->required()
                            ->formatStateUsing(fn ($state) => $state !== null ? number_format(((int) $state) / 100, 2, '.', '') : '0.00')
                            ->dehydrateStateUsing(fn ($state) => max(0, (int) round(((float) ($state ?? 0)) * 100))),

                        Forms\Components\TextInput::make('original_price')
                            ->label('原价 / 划线价（纸巾，可选）')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->formatStateUsing(fn ($state) => $state !== null ? number_format(((int) $state) / 100, 2, '.', '') : null)
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? max(0, (int) round(((float) $state) * 100)) : null),

                        Forms\Components\TextInput::make('duration_seconds')
                            ->label('视频总时长（秒）')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),

                        Forms\Components\TextInput::make('resolution')
                            ->label('清晰度 / 分辨率')
                            ->placeholder('例如：1080p / 4K')
                            ->maxLength(20),

                        Forms\Components\TextInput::make('file_size')
                            ->label('文件大小')
                            ->placeholder('例如：3.2 GB')
                            ->maxLength(64),

                        Forms\Components\DateTimePicker::make('recorded_at')
                            ->label('录制 / 发布时间')
                            ->seconds(false),

                        Forms\Components\TextInput::make('sort_order')
                            ->label('排序权重')
                            ->helperText('数值越大越靠前')
                            ->numeric()
                            ->default(0),

                        Forms\Components\Toggle::make('status')
                            ->label('上架状态')
                            ->default(true)
                            ->formatStateUsing(fn ($state) => (int) $state === LiveReplay::STATUS_ACTIVE)
                            ->dehydrateStateUsing(fn (bool $state) => $state ? LiveReplay::STATUS_ACTIVE : LiveReplay::STATUS_OFFLINE),
                    ])->columns(2),

                Forms\Components\Section::make('片段宫格缩略图（详情页展示）')
                    ->description('添加该录播各时间段的截图缩略图，前台将以宫格形式展示并支持点击查看大图。')
                    ->schema([
                        Forms\Components\Repeater::make('preview_grid')
                            ->label('宫格缩略图列表')
                            ->schema([
                                Forms\Components\TextInput::make('url')
                                    ->label('缩略图 URL / 路径')
                                    ->required()
                                    ->maxLength(500)
                                    ->columnSpan(2),

                                Forms\Components\TextInput::make('full_url')
                                    ->label('高清大图 URL（选填，留空复用缩略图）')
                                    ->maxLength(500)
                                    ->columnSpan(2),

                                Forms\Components\TextInput::make('timestamp')
                                    ->label('时间点（如 00:15:30）')
                                    ->maxLength(32),

                                Forms\Components\TextInput::make('label')
                                    ->label('片段备注（选填）')
                                    ->maxLength(64),
                            ])
                            ->columns(4)
                            ->reorderable()
                            ->collapsible()
                            ->cloneable()
                            ->defaultItems(0)
                            ->addActionLabel('添加片段缩略图')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('交付资源（仅免费或已购用户可见）')
                    ->schema([
                        Forms\Components\Select::make('delivery_type')
                            ->label('资源类型')
                            ->options(fn () => config('live_replay.delivery_types', []))
                            ->default('link')
                            ->required()
                            ->native(false),

                        Forms\Components\TextInput::make('delivery_summary')
                            ->label('公开资源摘要（未购可见）')
                            ->placeholder('例如：1080P MP4 约 3.2GB，含网盘与解压说明')
                            ->maxLength(255),

                        Forms\Components\Textarea::make('delivery_content')
                            ->label('私密资源内容（下载链接 / 提取码 / 解压密码 / 播放地址）')
                            ->helperText('安全隔离字段：未付费用户绝对无法通过接口或页面获取此内容。')
                            ->rows(5)
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('cover_img')
                    ->label('封面')
                    ->height(48)
                    ->width(84)
                    ->checkFileExistence(false)
                    ->state(fn (LiveReplay $record) => $record->resolveMediaUrl($record->cover_img)),

                Tables\Columns\TextColumn::make('title')
                    ->label('标题')
                    ->searchable()
                    ->limit(36)
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('streamer_name')
                    ->label('主播')
                    ->searchable()
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('platform')
                    ->label('平台')
                    ->placeholder('-')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('price')
                    ->label('售价')
                    ->sortable()
                    ->formatStateUsing(fn ($state) => (int) $state <= 0
                        ? '免费'
                        : number_format(((int) $state) / 100, 2, '.', '') . ' 纸巾')
                    ->badge()
                    ->color(fn ($state) => (int) $state <= 0 ? 'success' : 'warning'),

                Tables\Columns\TextColumn::make('preview_grid_count')
                    ->label('片段数')
                    ->state(fn (LiveReplay $record) => count($record->normalizedPreviewGrid()) . ' 张'),

                Tables\Columns\TextColumn::make('sales_count')
                    ->label('销量')
                    ->sortable(),

                Tables\Columns\IconColumn::make('status')
                    ->label('上架')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle'),

                Tables\Columns\TextColumn::make('recorded_at')
                    ->label('录制时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('上架状态')
                    ->options([
                        LiveReplay::STATUS_ACTIVE => '已上架',
                        LiveReplay::STATUS_OFFLINE => '已下架',
                    ]),
                Tables\Filters\SelectFilter::make('platform')
                    ->label('平台')
                    ->options(fn () => config('live_replay.platforms', [])),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLiveReplays::route('/'),
            'create' => Pages\CreateLiveReplay::route('/create'),
            'edit' => Pages\EditLiveReplay::route('/{record}/edit'),
        ];
    }
}
