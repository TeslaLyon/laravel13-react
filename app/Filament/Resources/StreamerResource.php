<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StreamerResource\Pages;
use App\Models\Streamer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class StreamerResource extends Resource
{
    protected static ?string $model = Streamer::class;

    protected static ?string $navigationGroup = '直播录播管理';

    protected static ?string $modelLabel = '主播';

    protected static ?string $pluralModelLabel = '主播管理';

    protected static ?string $navigationIcon = 'heroicon-o-microphone';

    protected static ?int $navigationSort = 1;

    protected static function configureR2ImageUpload(
        Forms\Components\FileUpload $component,
        string $directory,
        int $maxSizeKb = 5120,
    ): Forms\Components\FileUpload {
        return $component
            ->disk('r2')
            ->directory($directory)
            ->visibility('public')
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->maxSize($maxSizeKb)
            ->fetchFileInformation(false)
            ->deleteUploadedFileUsing(function (string|TemporaryUploadedFile $file, ?Streamer $record): void {
                if ($file instanceof TemporaryUploadedFile) {
                    $file->delete();
                    return;
                }

                if (!Streamer::isManagedR2Path($file)) {
                    return;
                }

                $cleanPath = ltrim(trim($file), '/');
                $savedPaths = $record ? $record->extractManagedR2Paths() : [];

                if (!in_array($cleanPath, $savedPaths, true)) {
                    Streamer::deleteR2Files([$cleanPath]);
                }
            });
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('主播基础档案')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('主播昵称 / 艺名')
                            ->required()
                            ->maxLength(120),

                        Forms\Components\TextInput::make('slug')
                            ->label('URL Slug')
                            ->helperText('留空时保存自动生成唯一标识')
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        Forms\Components\Select::make('platform')
                            ->label('主直播平台')
                            ->options(fn () => config('live_replay.platforms', []))
                            ->searchable()
                            ->native(false)
                            ->required(),

                        Forms\Components\TextInput::make('platform_user_id')
                            ->label('平台 ID / 房间号 / 用户名')
                            ->helperText('如抖音号、快手号、B站 UID、虎牙房间号或海外站用户名；同平台内不可重复')
                            ->maxLength(128)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Forms\Get $get) => $rule
                                    ->where('platform', $get('platform'))
                                    ->whereNotNull('platform_user_id')
                            ),

                        Forms\Components\TextInput::make('room_url')
                            ->label('直播间 / 个人主页链接')
                            ->url()
                            ->maxLength(500)
                            ->columnSpanFull(),

                        self::configureR2ImageUpload(
                            Forms\Components\FileUpload::make('avatar')
                                ->label('主播头像（上传至 R2）')
                                ->imageEditor()
                                ->helperText('支持 JPG/PNG/WebP/GIF，最大 5MB，自动上传至 Cloudflare R2'),
                            'streamers/avatars',
                            5120
                        ),

                        self::configureR2ImageUpload(
                            Forms\Components\FileUpload::make('banner')
                                ->label('主页横幅图（选填，上传至 R2）')
                                ->helperText('预留主播主页头图，最大 10MB'),
                            'streamers/banners',
                            10240
                        ),

                        Forms\Components\TagsInput::make('aliases')
                            ->label('曾用名 / 别名（回车添加）')
                            ->helperText('主播改名后可记录旧名，前台搜索时自动匹配')
                            ->placeholder('输入别名后按回车')
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('bio')
                            ->label('主播简介')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('扩展属性与关联')
                    ->schema([
                        Forms\Components\Select::make('gender')
                            ->label('性别')
                            ->options([
                                0 => '未知',
                                1 => '男',
                                2 => '女',
                                3 => '跨性别',
                            ])
                            ->default(0)
                            ->native(false),

                        Forms\Components\TextInput::make('country')
                            ->label('国家 / 地区代码')
                            ->placeholder('例如：CN / US / JP')
                            ->maxLength(16),

                        Forms\Components\Select::make('actor_id')
                            ->label('关联厂牌演员（可选）')
                            ->helperText('若该主播同时是 actors 表中的演员，可在此一键关联互通')
                            ->relationship('actor', 'name')
                            ->searchable()
                            ->native(false),

                        Forms\Components\Toggle::make('status')
                            ->label('启用状态')
                            ->default(true)
                            ->formatStateUsing(fn ($state) => (int) $state === Streamer::STATUS_ACTIVE)
                            ->dehydrateStateUsing(fn (bool $state) => $state ? Streamer::STATUS_ACTIVE : Streamer::STATUS_DISABLED),

                        Forms\Components\Repeater::make('social_links')
                            ->label('其他平台 / 社交媒体账号（选填）')
                            ->schema([
                                Forms\Components\Select::make('platform')
                                    ->label('平台')
                                    ->options(fn () => config('live_replay.platforms', []))
                                    ->searchable()
                                    ->native(false)
                                    ->required(),
                                Forms\Components\TextInput::make('account_id')
                                    ->label('账号 ID / 房间号')
                                    ->maxLength(128),
                                Forms\Components\TextInput::make('url')
                                    ->label('主页链接')
                                    ->url()
                                    ->maxLength(500),
                            ])
                            ->columns(3)
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel('添加其他平台账号')
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('avatar')
                    ->label('头像')
                    ->circular()
                    ->checkFileExistence(false)
                    ->state(fn (Streamer $record) => $record->resolveMediaUrl($record->avatar)),

                Tables\Columns\TextColumn::make('name')
                    ->label('主播昵称')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('platform')
                    ->label('主平台')
                    ->badge()
                    ->color('info')
                    ->searchable(),

                Tables\Columns\TextColumn::make('platform_user_id')
                    ->label('平台 ID')
                    ->placeholder('-')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('平台 ID 已复制')
                    ->fontFamily('mono')
                    ->size('xs'),

                Tables\Columns\TextColumn::make('replays_count')
                    ->label('录播数')
                    ->sortable()
                    ->badge()
                    ->color('warning'),

                Tables\Columns\TextColumn::make('actor.name')
                    ->label('关联演员')
                    ->placeholder('-')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\IconColumn::make('status')
                    ->label('启用')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle'),

                Tables\Columns\TextColumn::make('last_recorded_at')
                    ->label('最近录播')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('platform')
                    ->label('主平台')
                    ->options(fn () => config('live_replay.platforms', [])),
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options([
                        Streamer::STATUS_ACTIVE => '正常',
                        Streamer::STATUS_DISABLED => '停用',
                    ]),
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
            'index' => Pages\ListStreamers::route('/'),
            'create' => Pages\CreateStreamer::route('/create'),
            'edit' => Pages\EditStreamer::route('/{record}/edit'),
        ];
    }
}
