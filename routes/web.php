<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\LiveReplayController;
use App\Http\Controllers\ActorController;
use App\Http\Controllers\PictureController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\VipController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\VideoCorrectionController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\ActorCorrectionController;
use App\Http\Controllers\VideoSubtitleFeedbackController;
use App\Http\Controllers\VideoDownloadSubmissionController;
use App\Http\Controllers\VideoDownloadFeedbackController;
use App\Http\Controllers\Forum\ForumController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\UserSpaceController;
use App\Http\Controllers\Forum\ThreadController;
use App\Http\Controllers\Settings\ProfileBannerController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\MedalController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\GrowthController;
use App\Http\Controllers\AvatarDecorationController;
use Illuminate\Support\Facades\DB;

// 你能犯的最昂贵的错误，就是试图通过浪费时间来省钱。真正的顶尖高手，绝不会在自己的视野和眼界上妥协将就。
// TODO: 在执行 post 操作时发现登录 cookie 过期了，该如何处理？
// TODO：上线前查看SQL 语句并添加复合索引
// TODO:路由上添加限速器
// TODO:统一所有按钮的样式和大小：https://www.youtube.com/results?search_query=%E5%BD%AD%E5%9D%A6 （订阅、查看频道）
// TODO:增加用户上传头像、横幅内容审核功能，按添加时间排序
// TODO:支付方式选择 V 免签和 虎皮椒
// TODO:请问你需要我为你继续编写对应的 Laravel Eloquent Models（带关联关系），还是这个用于自动判定勋章发放的 MedalCriteriaEvaluator 规则匹配服务？
// TODO:当用户点赞某个帖子后过了一个月又取消了，那么怎么处理统计呢？还是说不将这种可以撤销的行为算入总积分什么的？
// TODO:在用户执行特殊操作时需要记录 ip 地址 v4 v6
// TODO：在 http://localhost/avatar-decorations 佩戴头饰时，如何更改 sidebar 中的头像头饰
// https://pdcams.com/cam/bongacams/DemonicAngel/
// TODO:前端支付页面的倒计时功能在切换到别的标签页后会暂停，导致支付超时后用户还在继续支付，应该在切换标签页时继续倒计时
// TODO：修复支付端 tmp_price 表有脏数据的问题
// TODO:跳转支付页面默认不要是空白的，能不能来个正在加载中的动画？
// TODO：将实际支付金额改为递增，因为考虑到一旦用户发现是递减的会重复下单，但是在递增的情况下，实际到账金额应该是实际支付金额
// TODO:充值指定金额赠送相应的纸巾
// TODO: 考虑直接跳转到支付有风险，则采用卡密方式充值，兑换卡密时增加支付时间校验，防止撞库
// TODO：检查返回到前端的字段是否安全

// Route::inertia('/', 'welcome')->name('home');

// Route::middleware(['auth', 'verified'])->group(function () {
//     Route::inertia('dashboard', 'dashboard')->name('dashboard');
// });
Route::middleware(['throttle:120,1'])->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/help', [HelpCenterController::class, 'index'])->name('help');
    Route::get('/help/category/{id}', [HelpCenterController::class, 'category'])->name('help.category');
    Route::get('/videos', [VideoController::class, 'index'])->name('videos.index');
    Route::get('/videos/{video}/{slug}', [VideoController::class, 'show'])->name('videos.show');
    Route::get('/live-replays', [LiveReplayController::class, 'index'])->name('live-replays.index');
    Route::get('/live-replays/{liveReplay}/{slug}', [LiveReplayController::class, 'show'])->name('live-replays.show');
    Route::get('/actors', [ActorController::class, 'index'])->name('actors.index');
    Route::get('/actors/{actor}/{slug}/{tab?}', [ActorController::class, 'show'])->name('actors.show');
    Route::get('/pictures', [PictureController::class, 'index'])->name('pictures.index');
    Route::get('/channels', [ChannelController::class, 'index'])->name('channels.index');
    Route::get('/channels/{channel}/{slug}/{tab?}', [ChannelController::class, 'show'])->where('tab', 'home|videos|photos|about')->name('channels.show');
    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/articles/{article}/{slug}', [ArticleController::class, 'show'])->name('articles.show');
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{category}/{slug}/{tab?}', [CategoryController::class, 'show'])
        ->where('tab', 'home|videos|photos')
        ->name('categories.show');
    Route::get('/store', [StoreController::class, 'index'])->name('store.index');
    Route::get('/store/product/{product}/{slug}', [StoreController::class, 'show'])->name('store.product.show');
    Route::get('/vip', [VipController::class, 'index'])->name('vip.index');

    Route::get('/@{user:name}/{tab?}', [UserSpaceController::class, 'show'])
        ->name('userspace.show');

    // 用户勋章荣誉馆详情页
    Route::get('/@{user:name}/medals', [MedalController::class, 'userMedals'])->name('user.medals');
});

Route::middleware(['throttle:60,1'])->group(function () {
    Route::get('/search', [SearchController::class, 'index'])->name('search');
    Route::prefix('search')->group(function () {
        Route::get('/global', [SearchController::class, 'global'])->name('search.global');
        Route::get('/actors', [SearchController::class, 'actors']);
        Route::get('/categories', [SearchController::class, 'categories']);
        Route::get('/tags', [SearchController::class, 'tags']);
    });
    Route::post('/videos/cascade-filters', [VideoController::class, 'getCascadeFilters']);
});

Route::match(['get', 'post'], '/wallet/notify', [WalletController::class, 'notify'])
    ->middleware('throttle:60,1')
    ->name('wallet.notify');

// 🎯 论坛模块路由组
Route::prefix('forum')->name('forum.')->middleware('throttle:120,1')->controller(ForumController::class)->group(function () {

    // 1. 论坛板块大厅首页: GET /forum
    Route::get('/', 'index')->name('index');

    // 2. 单个版块主题列表页: GET /forum/nodes/{id}
    Route::get('/nodes/{node}', 'show')->name('nodes.show');

    // 🎯 用户悬浮卡片公开接口（无需登录也可查看）
    Route::get('/users/{user}/hover-card', 'userHoverCard')
        ->name('users.hover-card');

    // 🎯 兼容: /threads/31-slug (第1页) 与 /threads/31-slug/page-3 (第3页)
    Route::get('/threads/{thread}/{slug?}/page-{page}', [ThreadController::class, 'page'])
        ->where(['page' => '[0-9]+'])
        ->name('threads.show.page');

    // 帖子详情展示
    Route::get('/threads/{thread}/{slug?}', [ThreadController::class, 'show'])
        ->name('threads.show');

    // 提交回帖 (需要登录中间件 auth 与邮箱验证 verified)
    Route::post('/threads/{thread}/posts', [ThreadController::class, 'storePost'])
        ->middleware(['auth', 'verified', 'throttle:10,1'])
        ->name('threads.posts.store');

});


// TODO: 该路由组下所有路由都需要检查在调用前是否验证了邮箱，没有的话就弹出提示框
Route::middleware(['auth', 'verified', 'throttle:60,1'])->group(function () {
    Route::post('/videos/{video}/{slug}/like', [VideoController::class, 'like'])
        ->name('videos.like');
    Route::post('/videos/{video}/{slug}/dislike', [VideoController::class, 'dislike'])
        ->name('videos.dislike');
    Route::post('/videos/{video}/{slug}/collect', [VideoController::class, 'collect'])
        ->name('videos.collect');
    Route::post('/videos/{video}/{slug}/watch-later', [VideoController::class, 'saveToWatchLater'])
        ->name('videos.watch.later');
    Route::get('/videos/{video}/{slug}/menu-status', [VideoController::class, 'menuStatus'])
        ->name('videos.menu.status');

    // 处理上传本地字幕文件或提交外部字幕链接
    Route::post('/videos/{video}/{slug}/subtitles/upload', [VideoController::class, 'subtitleUpload'])
        ->middleware('throttle:10,1')
        ->name('videos.subtitles.upload');

    // 处理提交求字幕申请
    Route::post('/videos/{video}/{slug}/subtitles/request', [VideoController::class, 'subtitleRequest'])
        ->middleware('throttle:10,1')
        ->name('videos.subtitles.request');
    Route::post('/videos/{video}/{slug}/subtitles/{subtitle}/download', [VideoController::class, 'subtitleDownload'])
        ->middleware('throttle:30,1')
        ->name('videos.subtitles.download');
    Route::post('/videos/{video}/{slug}/subtitles/{subtitle}/feedback', [VideoSubtitleFeedbackController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('subtitles.feedback.store');
    Route::post('/videos/{video}/{slug}/download-submission', [VideoDownloadSubmissionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('video.download-submission.store');
    Route::post('/videos/{video}/{slug}/downloads/{download}/feedback', [VideoDownloadFeedbackController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('videos.downloads.feedback.store');

    Route::post('/live-replays/{liveReplay}/{slug}/purchase', [LiveReplayController::class, 'purchase'])
        ->middleware('throttle:10,1')
        ->name('live-replays.purchase');


    Route::post('/channels/{channel}/{slug}/subscribe', [ChannelController::class, 'toggleSubscribe'])
        ->name('channels.subscribe');
    Route::get('/channels/{channel}/{slug}/subscribe-status', [ChannelController::class, 'subscribeStatus'])
        ->name('channels.subscribe.status');
    Route::post('/actors/{actor}/{slug}/follow', [ActorController::class, 'follow'])
        ->name('actors.follow');
    Route::get('/actors/{actor}/{slug}/menu-status', [ActorController::class, 'menuStatus'])
        ->name('actors.menu.status');
    Route::post('/actors/{actor}/{slug}/corrections', [ActorCorrectionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('actors.corrections.store');

    // Route::post('/videos/{video}/{slug}/report', [VideoController::class, 'report'])
    //     ->name('videos.report');
    Route::post('/videos/{video}/{slug}/corrections', [VideoCorrectionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('videos.corrections');

    // 提交全站通用反馈
    Route::post('/feedback', [FeedbackController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('feedback.store');


    Route::get('/settings/avatar', [ProfileController::class, 'editAvatar'])->name('profile.avatar.edit');
    Route::post('/settings/avatar/presigned-url', [ProfileController::class, 'presignedAvatarUrl'])
        ->middleware('throttle:30,1')
        ->name('profile.avatar.presigned');
    Route::post('/settings/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar.update');

    Route::get('/settings/banner', [ProfileBannerController::class, 'edit'])->name('profile.banner.edit');
    Route::post('/settings/banner', [ProfileBannerController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('profile.banner.update');
    Route::delete('/settings/banner', [ProfileBannerController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('profile.banner.destroy');

    Route::post('/subscribe/{type}/{id}', [SubscriptionController::class, 'subscribe'])
        ->name('entities.subscribe');

    Route::post('/unsubscribe/{type}/{id}', [SubscriptionController::class, 'unsubscribe'])
        ->name('entities.unsubscribe');

    Route::post('/notification/{type}/{id}', [SubscriptionController::class, 'updateNotification'])
        ->name('entities.notification.edit');

    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::get('/payment-methods', [WalletController::class, 'paymentMethods'])->name('wallet.payment-methods');
    Route::post('/deposit', [WalletController::class, 'deposit'])
        ->middleware('throttle:10,1')
        ->name('wallet.deposit');
    Route::get('/wallet/orders/{orderNo}/status', [WalletController::class, 'checkOrderStatus'])
        ->name('wallet.order.status');

    // 2. 登录用户切换勋章佩戴状态接口
    Route::post('/user/medals/{medal}/toggle-wear', [MedalController::class, 'toggleWear'])
        ->name('user.medals.toggle-wear');

    Route::get('/checkin', [CheckInController::class, 'index'])->name('checkin.index');
    Route::post('/checkin', [CheckInController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('checkin.store');

    Route::get('/user/center/growth', [GrowthController::class, 'index'])->name('growth.index');

    // 挂件列表页面
    Route::get('/avatar-decorations', [AvatarDecorationController::class, 'index'])
        ->name('avatar-decorations.index');

    // 切换佩戴 / 卸下挂件接口
    Route::post('/avatar-decorations/wear', [AvatarDecorationController::class, 'wear'])
        ->name('avatar-decorations.wear');
});

// 站内通知快捷入口与全部通知中心（仅需登录，未验证邮箱也可查看系统通知）
Route::middleware(['auth', 'throttle:60,1'])->prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/latest', 'latest')->name('latest');
    Route::post('/mark-all-read', 'markAllAsRead')->name('read-all');
    Route::post('/{id}/read', 'markAsRead')->name('read');
    Route::delete('/{id}', 'destroy')->name('destroy');
});

Route::get('/test-timezone', function () {
    // 1. 查询 PostgreSQL 当前会话生效的时区设置
    $pgTimezone = DB::selectOne('SHOW timezone')->TimeZone ?? null;

    // 2. 查询 PostgreSQL 当前事务时间戳
    $pgNow = DB::selectOne('SELECT NOW() as db_time')->db_time ?? null;

    return response()->json([
        'status' => 'success',
        'database_driver' => 'pgsql (PostgreSQL 18)',
        'configurations' => [
            'app_timezone' => config('app.timezone'),
            'php_default_timezone' => date_default_timezone_get(),
            'postgres_session_timezone' => $pgTimezone,
        ],
        'current_times' => [
            'carbon_now' => now()->toDateTimeString(),
            'php_date_now' => date('Y-m-d H:i:s'),
            'postgres_now' => $pgNow,
        ],
    ]);
})->middleware('throttle:30,1');


require __DIR__ . '/settings.php';
