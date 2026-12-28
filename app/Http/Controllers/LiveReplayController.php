<?php

namespace App\Http\Controllers;

use App\Enums\LiveReplayOrderStatus;
use App\Enums\LiveReplayPaymentMethod;
use App\Models\LiveReplay;
use App\Models\LiveReplayOrder;
use App\Models\Tag;
use App\Services\LiveReplayPurchaseService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class LiveReplayController extends Controller
{
    public function __construct(
        protected LiveReplayPurchaseService $purchaseService,
        protected WalletService $walletService,
    ) {
    }

    /**
     * 主播直播录播列表页
     */
    public function index(Request $request): Response
    {
        $keyword = trim((string) $request->input('q', ''));
        $platform = trim((string) $request->input('platform', ''));
        $streamer = trim((string) $request->input('streamer', ''));
        $tagFilter = trim((string) $request->input('tag', ''));
        $priceFilter = (string) $request->input('price', 'all');
        $sort = (string) $request->input('sort', 'latest');

        $platforms = LiveReplay::query()
            ->onSale()
            ->whereNotNull('platform')
            ->where('platform', '!=', '')
            ->distinct()
            ->orderBy('platform')
            ->pluck('platform')
            ->values()
            ->all();

        $availableTags = Tag::query()
            ->whereHas('liveReplays', fn ($q) => $q->onSale())
            ->withCount(['liveReplays' => fn ($q) => $q->onSale()])
            ->orderByDesc('live_replays_count')
            ->limit(24)
            ->get(['id', 'name', 'name_zh', 'slug'])
            ->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name_zh ?: $tag->name,
                'slug' => $tag->slug ?: (string) $tag->id,
                'count' => (int) ($tag->live_replays_count ?? 0),
            ])
            ->values()
            ->all();

        return Inertia::render('live-replay/index', [
            'breadcrumbs' => [
                ['title' => '首页', 'href' => route('home')],
                ['title' => '直播录播', 'href' => null],
            ],
            'filters' => [
                'q' => $keyword,
                'platform' => $platform,
                'streamer' => $streamer,
                'tag' => $tagFilter,
                'price' => $priceFilter,
                'sort' => $sort,
            ],
            'platforms' => $platforms,
            'availableTags' => $availableTags,
            'replays' => Inertia::defer(function () use ($request, $keyword, $platform, $streamer, $tagFilter, $priceFilter, $sort) {
                $user = $request->user();

                $query = LiveReplay::query()
                    ->onSale()
                    ->with([
                        'streamer:id,name,slug,avatar,platform,platform_user_id,room_url',
                        'tags:id,name,name_zh,slug',
                    ]);

                if ($keyword !== '') {
                    $like = '%' . mb_strtolower($keyword) . '%';
                    $query->where(function ($q) use ($like) {
                        $q->whereRaw('LOWER(title) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(streamer_name) LIKE ?', [$like])
                            ->orWhereRaw("LOWER(COALESCE(platform, '')) LIKE ?", [$like])
                            ->orWhereHas('streamer', function ($sq) use ($like) {
                                $sq->whereRaw('LOWER(name) LIKE ?', [$like])
                                    ->orWhereRaw("LOWER(COALESCE(platform_user_id, '')) LIKE ?", [$like])
                                    ->orWhereRaw("LOWER(CAST(COALESCE(aliases, '[]') AS TEXT)) LIKE ?", [$like]);
                            })
                            ->orWhereHas('tags', function ($tq) use ($like) {
                                $tq->whereRaw('LOWER(name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(name_zh) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
                            });
                    });
                }

                if ($platform !== '' && $platform !== 'all') {
                    $query->where('platform', $platform);
                }

                if ($streamer !== '') {
                    $query->where(function ($q) use ($streamer) {
                        if (ctype_digit($streamer)) {
                            $q->where('streamer_id', (int) $streamer);
                        } else {
                            $q->where('streamer_name', $streamer)
                                ->orWhereHas('streamer', fn ($sq) => $sq->where('name', $streamer)->orWhere('slug', $streamer));
                        }
                    });
                }

                if ($tagFilter !== '') {
                    $query->whereHas('tags', function ($tq) use ($tagFilter) {
                        if (ctype_digit($tagFilter)) {
                            $tq->where('tags.id', (int) $tagFilter);
                        } else {
                            $tq->where('tags.slug', $tagFilter)
                                ->orWhere('tags.name_zh', $tagFilter)
                                ->orWhere('tags.name', $tagFilter);
                        }
                    });
                }

                if ($priceFilter === 'free') {
                    $query->where('price', 0);
                } elseif ($priceFilter === 'paid') {
                    $query->where('price', '>', 0);
                }

                match ($sort) {
                    'popular' => $query->orderByDesc('views_count')->orderByDesc('id'),
                    'sales' => $query->orderByDesc('sales_count')->orderByDesc('id'),
                    'price_asc' => $query->orderBy('price')->orderByDesc('id'),
                    'price_desc' => $query->orderByDesc('price')->orderByDesc('id'),
                    default => $query->latestRecorded(),
                };

                $paginator = $query->paginate(12)->withQueryString();

                // 批量查询当前登录用户已购买的录播 ID，避免 N+1
                $purchasedIds = [];
                if ($user && $paginator->isNotEmpty()) {
                    $replayIds = $paginator->getCollection()->pluck('id')->all();
                    $purchasedIds = LiveReplayOrder::query()
                        ->where('user_id', $user->id)
                        ->whereIn('live_replay_id', $replayIds)
                        ->where('status', LiveReplayOrderStatus::PAID->value)
                        ->pluck('live_replay_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                }

                $purchasedLookup = array_flip($purchasedIds);

                return $paginator->through(fn (LiveReplay $replay) => $this->transformListItem(
                    $replay,
                    $replay->isFree() || isset($purchasedLookup[(int) $replay->id])
                ));
            }),
        ]);
    }

    /**
     * 主播直播录播详情页（含片段宫格缩略图与钱包/预留支付购买）
     */
    public function show(Request $request, LiveReplay $liveReplay, string $slug): Response|SymfonyResponse
    {
        abort_if((int) $liveReplay->status !== LiveReplay::STATUS_ACTIVE, 404);

        if ($liveReplay->slug && $liveReplay->slug !== $slug) {
            return redirect()->route('live-replays.show', [
                'liveReplay' => $liveReplay->id,
                'slug' => $liveReplay->slug,
            ], 301);
        }

        $liveReplay->increment('views_count');
        $liveReplay->loadMissing([
            'streamer:id,name,slug,avatar,platform,platform_user_id,room_url,bio',
            'tags:id,name,name_zh,slug',
        ]);
        $user = $request->user();
        $paidOrder = $this->purchaseService->getPaidOrder($user, $liveReplay);
        $hasPurchased = $paidOrder !== null;
        $isUnlocked = $liveReplay->isFree() || $hasPurchased;

        $walletBalance = null;
        if ($user) {
            $wallet = $this->walletService->getOrCreateWallet($user);
            $walletBalance = (int) $wallet->balance;
        }

        $previewGrid = array_map(function (array $item) use ($liveReplay) {
            return [
                'url' => $liveReplay->resolveMediaUrl($item['url']) ?? $item['url'],
                'full_url' => $liveReplay->resolveMediaUrl($item['full_url']) ?? $item['url'],
                'timestamp' => $item['timestamp'],
                'label' => $item['label'],
            ];
        }, $liveReplay->normalizedPreviewGrid());

        return Inertia::render('live-replay/show', [
            'breadcrumbs' => [
                ['title' => '首页', 'href' => route('home')],
                ['title' => '直播录播', 'href' => route('live-replays.index')],
                ['title' => $liveReplay->title, 'href' => null],
            ],
            'replay' => [
                'id' => $liveReplay->id,
                'title' => $liveReplay->title,
                'slug' => $liveReplay->slug,
                'streamer_id' => $liveReplay->streamer_id,
                'streamer_name' => $liveReplay->streamer?->name ?? $liveReplay->streamer_name,
                'streamer_avatar' => $liveReplay->resolveMediaUrl($liveReplay->streamer?->avatar ?? $liveReplay->streamer_avatar),
                'platform' => $liveReplay->streamer?->platform ?? $liveReplay->platform,
                'streamer' => $liveReplay->streamer ? [
                    'id' => $liveReplay->streamer->id,
                    'name' => $liveReplay->streamer->name,
                    'slug' => $liveReplay->streamer->slug,
                    'avatar' => $liveReplay->resolveMediaUrl($liveReplay->streamer->avatar),
                    'platform' => $liveReplay->streamer->platform,
                    'platform_user_id' => $liveReplay->streamer->platform_user_id,
                    'room_url' => $liveReplay->streamer->room_url,
                ] : null,
                'cover_img' => $liveReplay->resolveMediaUrl($liveReplay->cover_img),
                'preview_grid' => $previewGrid,
                'preview_count' => count($previewGrid),
                'duration_seconds' => (int) $liveReplay->duration_seconds,
                'duration_formatted' => $liveReplay->duration_formatted,
                'resolution' => $liveReplay->resolution ? strtoupper($liveReplay->resolution) : null,
                'file_size' => $liveReplay->file_size,
                'recorded_at' => $liveReplay->recorded_at?->toISOString(),
                'created_at' => $liveReplay->created_at?->toISOString(),
                'price' => (int) $liveReplay->price,
                'original_price' => $liveReplay->original_price !== null ? (int) $liveReplay->original_price : null,
                'is_free' => $liveReplay->isFree(),
                'has_discount' => $liveReplay->hasDiscount(),
                'description' => $liveReplay->description,
                'delivery_type' => $liveReplay->delivery_type,
                'delivery_type_label' => $liveReplay->deliveryTypeLabel(),
                'delivery_summary' => $liveReplay->delivery_summary,
                // 私密交付内容：仅在免费或已购买时显式返回
                'delivery_content' => $isUnlocked ? $liveReplay->delivery_content : null,
                'views_count' => (int) $liveReplay->views_count,
                'sales_count' => (int) $liveReplay->sales_count,
                'is_unlocked' => $isUnlocked,
                'has_purchased' => $hasPurchased,
                'purchased_order_no' => $paidOrder?->order_no,
                'purchased_at' => $paidOrder?->paid_at?->toISOString(),
                'tags' => $this->formatTags($liveReplay),
            ],
            'walletBalance' => $walletBalance,
            'paymentMethods' => $this->purchaseService->getPaymentMethods(),
            'relatedReplays' => Inertia::defer(function () use ($liveReplay) {
                $tagIds = $liveReplay->tags->pluck('id')->all();

                return LiveReplay::query()
                    ->onSale()
                    ->with([
                        'streamer:id,name,slug,avatar,platform,platform_user_id',
                        'tags:id,name,name_zh,slug',
                    ])
                    ->where('id', '!=', $liveReplay->id)
                    ->when(!empty($tagIds), function ($q) use ($liveReplay, $tagIds) {
                        $placeholders = implode(',', array_fill(0, count($tagIds), '?'));
                        $q->orderByRaw(
                            "CASE WHEN streamer_name = ? THEN 0 WHEN EXISTS (SELECT 1 FROM live_replay_tag WHERE live_replay_tag.live_replay_id = live_replays.id AND live_replay_tag.tag_id IN ({$placeholders})) THEN 1 ELSE 2 END",
                            [$liveReplay->streamer_name, ...$tagIds]
                        );
                    }, function ($q) use ($liveReplay) {
                        $q->orderByRaw('CASE WHEN streamer_name = ? THEN 0 ELSE 1 END', [$liveReplay->streamer_name]);
                    })
                    ->latestRecorded()
                    ->limit(6)
                    ->get()
                    ->map(fn (LiveReplay $item) => $this->transformListItem($item, $item->isFree()))
                    ->values()
                    ->all();
            }),
        ]);
    }

    /**
     * 购买直播录播（当前开启钱包纸巾付款，预留支付宝/微信在线支付通道）
     */
    public function purchase(Request $request, LiveReplay $liveReplay, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(LiveReplayPaymentMethod::values())],
        ], [
            'payment_method.required' => '请选择支付方式',
            'payment_method.in' => '不支持的支付方式',
        ]);

        try {
            $result = $this->purchaseService->purchase(
                user: $request->user(),
                replay: $liveReplay,
                paymentMethod: $validated['payment_method'],
            );

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'status' => $result['status'],
                    'already_purchased' => $result['already_purchased'],
                    'order_no' => $result['order']?->order_no,
                    'paid_at' => $result['order']?->paid_at?->toISOString(),
                    'wallet_balance' => $result['wallet_balance'],
                    'delivery_content' => $result['delivery_content'],
                    'is_unlocked' => true,
                    'has_purchased' => $result['order'] !== null,
                    'pay_url' => $result['order']?->pay_url,
                ],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => '支付处理失败，请稍后重试',
            ], 500);
        }
    }

    /**
     * 将录播模型转换为列表卡片数据结构
     *
     * @return array<string, mixed>
     */
    protected function transformListItem(LiveReplay $replay, bool $isUnlocked): array
    {
        $gridCount = count($replay->normalizedPreviewGrid());

        return [
            'id' => $replay->id,
            'title' => $replay->title,
            'slug' => $replay->slug,
            'streamer_id' => $replay->streamer_id,
            'streamer_name' => $replay->relationLoaded('streamer') && $replay->streamer
                ? $replay->streamer->name
                : $replay->streamer_name,
            'streamer_avatar' => $replay->resolveMediaUrl(
                $replay->relationLoaded('streamer') && $replay->streamer
                    ? ($replay->streamer->avatar ?? $replay->streamer_avatar)
                    : $replay->streamer_avatar
            ),
            'platform' => $replay->relationLoaded('streamer') && $replay->streamer
                ? $replay->streamer->platform
                : $replay->platform,
            'cover_img' => $replay->resolveMediaUrl($replay->cover_img),
            'preview_count' => $gridCount,
            'duration_seconds' => (int) $replay->duration_seconds,
            'duration_formatted' => $replay->duration_formatted,
            'resolution' => $replay->resolution ? strtoupper($replay->resolution) : null,
            'file_size' => $replay->file_size,
            'recorded_at' => $replay->recorded_at?->toISOString(),
            'created_at' => $replay->created_at?->toISOString(),
            'price' => (int) $replay->price,
            'original_price' => $replay->original_price !== null ? (int) $replay->original_price : null,
            'is_free' => $replay->isFree(),
            'has_discount' => $replay->hasDiscount(),
            'views_count' => (int) $replay->views_count,
            'sales_count' => (int) $replay->sales_count,
            'is_unlocked' => $isUnlocked,
            'tags' => $this->formatTags($replay),
        ];
    }

    /**
     * 格式化标签数组
     *
     * @return array<int, array{id: int, name: string, slug: string}>
     */
    protected function formatTags(LiveReplay $replay): array
    {
        if (!$replay->relationLoaded('tags')) {
            return [];
        }

        return $replay->tags->map(fn (Tag $tag) => [
            'id' => $tag->id,
            'name' => $tag->name_zh ?: $tag->name,
            'slug' => $tag->slug ?: (string) $tag->id,
        ])->values()->all();
    }
}
