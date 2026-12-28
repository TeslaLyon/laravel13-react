<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LiveReplayResource\Pages;
use App\Models\LiveReplay;
use App\Models\Streamer;
use App\Models\Tag;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class LiveReplayResource extends Resource
{
    protected static ?string $model = LiveReplay::class;

    protected static ?string $navigationGroup = '直播录播管理';

    protected static ?string $modelLabel = '直播录播';

    protected static ?string $pluralModelLabel = '直播录播';

    protected static ?string $navigationIcon = 'heroicon-o-signal';

    protected static ?int $navigationSort = 2;

    /**
     * 为直播录播表单的图片上传组件统一配置 R2 直传及取消/移除清理逻辑
     */
    protected static function configureR2ImageUpload(
        Forms\Components\FileUpload $component,
        string $directory,
        int $maxSizeKb = 10240,
    ): Forms\Components\FileUpload {
        return $component
            ->disk('r2')
            ->directory($directory)
            ->visibility('public')
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->maxSize($maxSizeKb)
            ->fetchFileInformation(false)
            ->deleteUploadedFileUsing(function (string|TemporaryUploadedFile $file, ?LiveReplay $record): void {
                // 1. 若是尚未保存的临时上传文件，立即删除临时文件
                if ($file instanceof TemporaryUploadedFile) {
                    $file->delete();
                    return;
                }

                // 2. 若文件尚未被当前已保存记录引用（如新建页或编辑页刚传完又点取消），立即从 R2 删除
                if (!LiveReplay::isManagedR2Path($file)) {
                    return;
                }

                $cleanPath = ltrim(trim($file), '/');
                $savedPaths = $record ? $record->extractManagedR2Paths() : [];

                if (!in_array($cleanPath, $savedPaths, true)) {
                    LiveReplay::deleteR2Files([$cleanPath]);
                }
                // 注：已入库且仍被当前记录引用的旧文件，会在点击“保存”后由 LiveReplay::updated 钩子统一清理，
                // 避免管理员误点移除后放弃编辑/刷新页面导致线上裂图。
            });
    }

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

                        Forms\Components\Select::make('streamer_id')
                            ->label('选择主播')
                            ->helperText('支持搜索主播昵称、平台或平台 ID；如尚未建档可点击右侧 + 号快速新建，保存时自动同步昵称/头像/平台')
                            ->relationship('streamer', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Streamer $record): string => $record->displayOptionLabel())
                            ->searchable(['name', 'platform', 'platform_user_id'])
                            ->preload()
                            ->native(false)
                            ->required()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('主播昵称')
                                    ->required()
                                    ->maxLength(120),
                                Forms\Components\Select::make('platform')
                                    ->label('主直播平台')
                                    ->options(fn () => config('live_replay.platforms', []))
                                    ->searchable()
                                    ->native(false)
                                    ->required(),
                                Forms\Components\TextInput::make('platform_user_id')
                                    ->label('平台 ID / 房间号')
                                    ->maxLength(128),
                                Forms\Components\TextInput::make('room_url')
                                    ->label('直播间 / 主页链接（选填）')
                                    ->url()
                                    ->maxLength(500),
                                Forms\Components\FileUpload::make('avatar')
                                    ->label('主播头像（选填，上传至 R2）')
                                    ->disk('r2')
                                    ->directory('streamers/avatars')
                                    ->visibility('public')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                                    ->maxSize(5120)
                                    ->fetchFileInformation(false),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $platform = trim((string) $data['platform']);
                                $platformUserId = filled($data['platform_user_id'] ?? null)
                                    ? trim((string) $data['platform_user_id'])
                                    : null;

                                if ($platformUserId !== null) {
                                    $existing = Streamer::query()
                                        ->where('platform', $platform)
                                        ->where('platform_user_id', $platformUserId)
                                        ->first();
                                    if ($existing) {
                                        return (int) $existing->id;
                                    }
                                }

                                $streamer = Streamer::create([
                                    'name' => trim((string) $data['name']),
                                    'platform' => $platform,
                                    'platform_user_id' => $platformUserId,
                                    'room_url' => $data['room_url'] ?? null,
                                    'avatar' => $data['avatar'] ?? null,
                                    'status' => Streamer::STATUS_ACTIVE,
                                ]);

                                return (int) $streamer->id;
                            })
                            ->columnSpanFull(),

                        Forms\Components\Select::make('tags')
                            ->label('标签（用于分类与搜索）')
                            ->helperText('可多选搜索已有标签，或点击右侧 + 号快速新建')
                            ->relationship('tags', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Tag $record): string => $record->name_zh ?: $record->name)
                            ->multiple()
                            ->preload()
                            ->searchable(['name', 'name_zh', 'slug'])
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name_zh')
                                    ->label('标签中文名')
                                    ->required()
                                    ->maxLength(64),
                                Forms\Components\TextInput::make('name')
                                    ->label('标签英文名 / 标识（选填，留空同中文名）')
                                    ->maxLength(64),
                                Forms\Components\TextInput::make('slug')
                                    ->label('Slug（选填，留空自动生成）')
                                    ->maxLength(64),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $nameZh = trim((string) $data['name_zh']);
                                $name = trim((string) ($data['name'] ?? '')) ?: $nameZh;

                                $existing = Tag::query()
                                    ->where('name_zh', $nameZh)
                                    ->orWhere('name', $name)
                                    ->first();

                                if ($existing) {
                                    return (int) $existing->id;
                                }

                                // 若存在已被软删除的同名标签，直接恢复复用，避免唯一索引冲突
                                $trashedId = DB::table('tags')
                                    ->where('name_zh', $nameZh)
                                    ->orWhere('name', $name)
                                    ->value('id');
                                if ($trashedId) {
                                    DB::table('tags')->where('id', $trashedId)->update(['deleted_at' => null]);

                                    return (int) $trashedId;
                                }

                                $baseSlug = trim((string) ($data['slug'] ?? ''));
                                $slug = $baseSlug !== ''
                                    ? Str::slug($baseSlug)
                                    : Str::slug($name);

                                if ($slug === '') {
                                    $slug = 'tag-' . Str::lower(Str::random(8));
                                }

                                while (DB::table('tags')->where('slug', $slug)->exists()) {
                                    $slug = Str::limit($slug, 48, '') . '-' . Str::lower(Str::random(4));
                                }

                                $tag = Tag::create([
                                    'name' => $name,
                                    'name_zh' => $nameZh,
                                    'slug' => $slug,
                                ]);

                                return (int) $tag->id;
                            })
                            ->columnSpanFull(),

                        self::configureR2ImageUpload(
                            Forms\Components\FileUpload::make('cover_img')
                                ->label('列表封面图（必传，上传至 R2）')
                                ->required()
                                ->helperText('建议 16:9 横图，最大 10MB，自动上传至 Cloudflare R2'),
                            'live-replays/covers',
                            10240
                        )->columnSpanFull(),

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

                Forms\Components\Section::make('片段宫格缩略图（必传，详情页展示）')
                    ->description('至少上传 1 张该录播各时间段的截图缩略图至 Cloudflare R2，前台将以宫格形式展示并支持点击查看大图。')
                    ->schema([
                        Forms\Components\Repeater::make('preview_grid')
                            ->label('宫格缩略图列表（至少 1 张）')
                            ->schema([
                                self::configureR2ImageUpload(
                                    Forms\Components\FileUpload::make('url')
                                        ->label('缩略图（上传至 R2）')
                                        ->required(),
                                    'live-replays/previews',
                                    10240
                                )->columnSpan(2),

                                self::configureR2ImageUpload(
                                    Forms\Components\FileUpload::make('full_url')
                                        ->label('高清大图（选填，留空复用缩略图）'),
                                    'live-replays/previews/full',
                                    15360
                                )->columnSpan(2),

                                Forms\Components\TextInput::make('timestamp')
                                    ->label('时间点（如 00:15:30）')
                                    ->maxLength(32)
                                    ->columnSpan(2),

                                Forms\Components\TextInput::make('label')
                                    ->label('片段备注（选填）')
                                    ->maxLength(64)
                                    ->columnSpan(2),
                            ])
                            ->columns(4)
                            ->reorderable()
                            ->collapsible()
                            ->cloneable()
                            ->defaultItems(1)
                            ->minItems(1)
                            ->required()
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

                Tables\Columns\TextColumn::make('tags.name_zh')
                    ->label('标签')
                    ->state(fn (LiveReplay $record) => $record->tags
                        ->map(fn (Tag $tag) => $tag->name_zh ?: $tag->name)
                        ->values()
                        ->all())
                    ->badge()
                    ->limitList(3)
                    ->color('warning')
                    ->placeholder('-'),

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
                Tables\Filters\SelectFilter::make('streamer_id')
                    ->label('主播')
                    ->relationship('streamer', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Streamer $record): string => $record->displayOptionLabel())
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('platform')
                    ->label('平台')
                    ->options(fn () => config('live_replay.platforms', [])),
                Tables\Filters\SelectFilter::make('tags')
                    ->label('标签')
                    ->relationship('tags', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Tag $record): string => $record->name_zh ?: $record->name)
                    ->multiple()
                    ->searchable()
                    ->preload(),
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
