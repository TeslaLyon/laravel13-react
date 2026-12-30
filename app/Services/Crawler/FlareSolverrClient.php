<?php

namespace App\Services\Crawler;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * FlareSolverr 全局统一客户端
 *
 * 核心保护机制（针对 ARM64 环境下 Chromium 易卡死、脱管的问题）：
 * 1. 全局 Redis 分布式锁：强制同一时刻最多只有 1 个请求进入 FlareSolverr。
 * 2. 无状态优先：默认剥离 session 参数，使用单次无状态请求，避免常驻 Chromium 进程泄漏。
 * 3. 禁止异常重试风暴：单次请求超时/500 后绝不立刻 sessions.destroy + sessions.create 重试。
 * 4. 失败退避 + 熔断降级：单次失败短退避，连续失败达到阈值后触发全局熔断，快速返回由调用方降级直连。
 */
class FlareSolverrClient
{
    private const LOCK_KEY = 'crawler:flaresolverr:global_lock';
    private const FAILURES_KEY = 'crawler:flaresolverr:consecutive_failures';
    private const BACKOFF_KEY = 'crawler:flaresolverr:backoff_until';
    private const CIRCUIT_KEY = 'crawler:flaresolverr:circuit_open_until';

    /**
     * 规范化 FlareSolverr /v1 端点地址
     */
    public function normalizeEndpoint(string $url): string
    {
        $cleanUrl = rtrim(trim($url), '/');
        if ($cleanUrl === '') {
            return '';
        }

        return str_ends_with($cleanUrl, '/v1') ? $cleanUrl : "{$cleanUrl}/v1";
    }

    /**
     * 发送单次无状态请求（强制串行 + 退避 + 熔断，绝不重试）
     */
    public function request(string $flaresolverrUrl, array $payload, int $timeout = 75): array
    {
        $endpoint = $this->normalizeEndpoint($flaresolverrUrl);
        if ($endpoint === '') {
            return $this->failureResult('未配置 FlareSolverr URL');
        }

        // 无状态请求强制剥离 session，防止调用方残留参数创建常驻 Chromium
        unset($payload['session']);

        // 1. 进锁前快速检查熔断/退避，避免无意义排队等待
        $blocked = $this->checkAvailability();
        if ($blocked !== null) {
            return $blocked;
        }

        $lockWait = max(1, (int) config('services.flaresolverr.lock_wait', 90));
        $lockTtl = max((int) config('services.flaresolverr.lock_ttl', 120), $timeout + 30);

        try {
            $lock = $this->store()->lock(self::LOCK_KEY, $lockTtl);

            return $lock->block($lockWait, function () use ($endpoint, $payload, $timeout) {
                // 2. 持锁后二次检查，防止上一个持有者刚刚触发退避或熔断
                $blocked = $this->checkAvailability();
                if ($blocked !== null) {
                    return $blocked;
                }

                $result = $this->sendSingleRequest($endpoint, $payload, $timeout);
                $this->cooldownPause();

                return $result;
            });
        } catch (LockTimeoutException) {
            Log::warning("⏳ FlareSolverr 全局串行锁等待超时 ({$lockWait}s)，跳过本次请求并降级处理");

            return $this->failureResult(
                "FlareSolverr 繁忙，等待全局串行锁超时 ({$lockWait}s)",
                lockTimeout: true
            );
        } catch (Throwable $e) {
            Log::error("FlareSolverr 全局锁或缓存异常: {$e->getMessage()}");

            return $this->failureResult(
                "FlareSolverr 分布式锁不可用: {$e->getMessage()}",
                lockTimeout: true
            );
        }
    }

    /**
     * 在全局串行锁保护下使用一次性临时会话执行多步操作（如自动登录）
     *
     * - 仅在会话创建成功且过程中未发生超时/崩溃时，于 finally 中发送一次 sessions.destroy。
     * - 若请求超时/500，绝不立刻补发 sessions.destroy，以免雪上加霜拖死卡住的 Chromium。
     *
     * @param  callable(callable(array, int=): array, string): mixed  $callback
     * @return array{ok: bool, result: mixed, message: string, circuit_open: bool, backoff: bool, lock_timeout: bool}
     */
    public function withEphemeralSession(
        string $flaresolverrUrl,
        callable $callback,
        ?string $proxy = null,
        int $createTimeout = 25
    ): array {
        $endpoint = $this->normalizeEndpoint($flaresolverrUrl);
        if ($endpoint === '') {
            return [
                'ok'           => false,
                'result'       => null,
                'message'      => '未配置 FlareSolverr URL',
                'circuit_open' => false,
                'backoff'      => false,
                'lock_timeout' => false,
            ];
        }

        $blocked = $this->checkAvailability();
        if ($blocked !== null) {
            return [
                'ok'           => false,
                'result'       => null,
                'message'      => $blocked['message'],
                'circuit_open' => $blocked['circuit_open'],
                'backoff'      => $blocked['backoff'],
                'lock_timeout' => false,
            ];
        }

        $lockWait = max(1, (int) config('services.flaresolverr.lock_wait', 90));
        // 多步登录可能包含 create + get + post + verify，给予更充足的锁 TTL
        $lockTtl = max((int) config('services.flaresolverr.lock_ttl', 120), 240);

        try {
            $lock = $this->store()->lock(self::LOCK_KEY, $lockTtl);

            return $lock->block($lockWait, function () use ($endpoint, $callback, $proxy, $createTimeout) {
                $blocked = $this->checkAvailability();
                if ($blocked !== null) {
                    return [
                        'ok'           => false,
                        'result'       => null,
                        'message'      => $blocked['message'],
                        'circuit_open' => $blocked['circuit_open'],
                        'backoff'      => $blocked['backoff'],
                        'lock_timeout' => false,
                    ];
                }

                $sessionId = 'sess_tmp_' . bin2hex(random_bytes(4));
                $sessionCreated = false;
                $shouldDestroy = false;
                $requestSent = false;

                try {
                    $createPayload = [
                        'cmd'     => 'sessions.create',
                        'session' => $sessionId,
                    ];
                    if (!empty($proxy)) {
                        $createPayload['proxy'] = ['url' => $proxy];
                    }

                    $requestSent = true;
                    $createRes = $this->sendSingleRequest($endpoint, $createPayload, $createTimeout);
                    $alreadyExists = str_contains(strtolower($createRes['message'] ?? ''), 'already exists');

                    if (!$createRes['ok'] && !$alreadyExists) {
                        return [
                            'ok'           => false,
                            'result'       => null,
                            'message'      => '创建临时会话失败: ' . $createRes['message'],
                            'circuit_open' => $createRes['circuit_open'],
                            'backoff'      => $createRes['backoff'],
                            'lock_timeout' => false,
                        ];
                    }

                    $sessionCreated = true;
                    $shouldDestroy = true;

                    $send = function (array $payload, int $timeout = 75) use ($endpoint, $sessionId, &$shouldDestroy): array {
                        $payload['session'] = $sessionId;
                        $res = $this->sendSingleRequest($endpoint, $payload, $timeout);
                        if (!$res['ok'] && empty($res['rate_limited'])) {
                            // 出现超时/500/崩溃时禁止在 finally 中立刻 destroy 拖死 Chromium
                            $shouldDestroy = false;
                        }

                        return $res;
                    };

                    $callbackResult = $callback($send, $sessionId);

                    return [
                        'ok'           => true,
                        'result'       => $callbackResult,
                        'message'      => 'OK',
                        'circuit_open' => false,
                        'backoff'      => false,
                        'lock_timeout' => false,
                    ];
                } finally {
                    if ($sessionCreated && $shouldDestroy) {
                        $this->destroySessionQuietly($endpoint, $sessionId);
                    } elseif ($sessionCreated && !$shouldDestroy) {
                        Log::warning("⚠️ FlareSolverr 临时会话 [{$sessionId}] 发生异常，跳过立即 sessions.destroy 以避免拖死 Chromium");
                    }

                    if ($requestSent) {
                        $this->cooldownPause();
                    }
                }
            });
        } catch (LockTimeoutException) {
            Log::warning("⏳ FlareSolverr 全局串行锁等待超时 ({$lockWait}s)，跳过本次临时会话操作");

            return [
                'ok'           => false,
                'result'       => null,
                'message'      => "FlareSolverr 繁忙，等待全局串行锁超时 ({$lockWait}s)",
                'circuit_open' => false,
                'backoff'      => false,
                'lock_timeout' => true,
            ];
        } catch (Throwable $e) {
            Log::error("FlareSolverr 全局锁或缓存异常: {$e->getMessage()}");

            return [
                'ok'           => false,
                'result'       => null,
                'message'      => "FlareSolverr 分布式锁不可用: {$e->getMessage()}",
                'circuit_open' => false,
                'backoff'      => false,
                'lock_timeout' => true,
            ];
        }
    }

    /**
     * 检查熔断器与单次失败退避状态
     */
    protected function checkAvailability(): ?array
    {
        try {
            $now = time();
            $circuitUntil = (int) $this->store()->get(self::CIRCUIT_KEY, 0);
            if ($circuitUntil > $now) {
                $remain = $circuitUntil - $now;
                Log::warning("🛑 FlareSolverr 熔断保护中（剩余 {$remain}s），跳过调用并降级直连");

                return $this->failureResult(
                    "FlareSolverr 熔断保护中（剩余 {$remain}s）",
                    circuitOpen: true
                );
            }

            $backoffUntil = (int) $this->store()->get(self::BACKOFF_KEY, 0);
            if ($backoffUntil > $now) {
                $remain = $backoffUntil - $now;
                Log::warning("⏸️ FlareSolverr 失败退避冷却中（剩余 {$remain}s），跳过调用并降级直连");

                return $this->failureResult(
                    "FlareSolverr 失败退避中（剩余 {$remain}s）",
                    backoff: true
                );
            }
        } catch (Throwable $e) {
            Log::warning("读取 FlareSolverr 熔断状态失败: {$e->getMessage()}");
        }

        return null;
    }

    /**
     * 执行单次 HTTP POST（调用方必须已持有全局锁）
     */
    protected function sendSingleRequest(string $endpoint, array $payload, int $timeout): array
    {
        $startTime = microtime(true);

        try {
            $response = Http::timeout($timeout)->post($endpoint, $payload);
            $elapsed = round(microtime(true) - $startTime, 2);
            $statusCode = $response->status();
            $body = $response->body();
            $data = $response->json();
            $data = is_array($data) ? $data : [];
            $fsStatus = strtolower((string) ($data['status'] ?? ''));
            $rawMsg = (string) ($data['message'] ?? '');

            if ($response->successful() && $fsStatus === 'ok') {
                $this->recordSuccess();

                return [
                    'ok'           => true,
                    'status_code'  => $statusCode,
                    'data'         => $data,
                    'body'         => $body,
                    'message'      => $rawMsg !== '' ? $rawMsg : 'OK',
                    'elapsed'      => $elapsed,
                    'circuit_open' => false,
                    'backoff'      => false,
                    'lock_timeout' => false,
                    'rate_limited' => false,
                ];
            }

            $message = $rawMsg !== '' ? $rawMsg : ($body !== '' ? mb_substr($body, 0, 300) : "HTTP {$statusCode}");
            $isRateLimited = $this->looksLikeTargetRateLimit($message, (int) ($data['solution']['status'] ?? 0));

            if ($isRateLimited) {
                return [
                    'ok'           => false,
                    'status_code'  => $statusCode,
                    'data'         => $data,
                    'body'         => $body,
                    'message'      => $message,
                    'elapsed'      => $elapsed,
                    'circuit_open' => false,
                    'backoff'      => false,
                    'lock_timeout' => false,
                    'rate_limited' => true,
                ];
            }

            $state = $this->recordFailure($message);

            return [
                'ok'           => false,
                'status_code'  => $statusCode,
                'data'         => $data,
                'body'         => $body,
                'message'      => $message,
                'elapsed'      => $elapsed,
                'circuit_open' => $state['circuit_open'],
                'backoff'      => $state['backoff'],
                'lock_timeout' => false,
                'rate_limited' => false,
            ];
        } catch (Throwable $e) {
            $elapsed = round(microtime(true) - $startTime, 2);
            $message = $e->getMessage();
            $isRateLimited = $this->looksLikeTargetRateLimit($message, 0);

            if ($isRateLimited) {
                return [
                    'ok'           => false,
                    'status_code'  => 0,
                    'data'         => [],
                    'body'         => '',
                    'message'      => $message,
                    'elapsed'      => $elapsed,
                    'circuit_open' => false,
                    'backoff'      => false,
                    'lock_timeout' => false,
                    'rate_limited' => true,
                ];
            }

            $state = $this->recordFailure($message);

            return [
                'ok'           => false,
                'status_code'  => 0,
                'data'         => [],
                'body'         => '',
                'message'      => $message,
                'elapsed'      => $elapsed,
                'circuit_open' => $state['circuit_open'],
                'backoff'      => $state['backoff'],
                'lock_timeout' => false,
                'rate_limited' => false,
            ];
        }
    }

    /**
     * 成功时清零连续失败计数与退避/熔断状态
     */
    protected function recordSuccess(): void
    {
        try {
            $store = $this->store();
            $store->forget(self::FAILURES_KEY);
            $store->forget(self::BACKOFF_KEY);
            $store->forget(self::CIRCUIT_KEY);
        } catch (Throwable) {
        }
    }

    /**
     * 失败时累加计数：首次失败短退避，连续失败达到阈值后触发熔断
     *
     * @return array{circuit_open: bool, backoff: bool}
     */
    protected function recordFailure(string $reason): array
    {
        $threshold = max(1, (int) config('services.flaresolverr.failure_threshold', 2));
        $backoffSeconds = max(1, (int) config('services.flaresolverr.backoff_seconds', 15));
        $circuitCooldown = max(30, (int) config('services.flaresolverr.circuit_cooldown', 300));

        try {
            $store = $this->store();
            $failures = ((int) $store->get(self::FAILURES_KEY, 0)) + 1;
            $store->put(self::FAILURES_KEY, $failures, 600);

            if ($failures >= $threshold) {
                $store->put(self::CIRCUIT_KEY, time() + $circuitCooldown, $circuitCooldown);
                $store->forget(self::BACKOFF_KEY);
                Log::error("🛑 FlareSolverr 连续失败 {$failures} 次，触发全局熔断 {$circuitCooldown}s（原因: {$reason}）");

                return ['circuit_open' => true, 'backoff' => false];
            }

            $store->put(self::BACKOFF_KEY, time() + $backoffSeconds, $backoffSeconds);
            Log::warning("⏸️ FlareSolverr 请求失败 ({$failures}/{$threshold})，进入退避 {$backoffSeconds}s（原因: {$reason}）");

            return ['circuit_open' => false, 'backoff' => true];
        } catch (Throwable $e) {
            Log::warning("写入 FlareSolverr 熔断状态失败: {$e->getMessage()}");

            return ['circuit_open' => false, 'backoff' => false];
        }
    }

    /**
     * 静默销毁临时会话（仅在会话健康结束时调用）
     */
    protected function destroySessionQuietly(string $endpoint, string $sessionId): void
    {
        try {
            Http::timeout(8)->post($endpoint, [
                'cmd'     => 'sessions.destroy',
                'session' => $sessionId,
            ]);
        } catch (Throwable $e) {
            Log::warning("清理 FlareSolverr 临时会话 [{$sessionId}] 异常: {$e->getMessage()}");
        }
    }

    /**
     * 两次请求间的短暂冷却，给 ARM64 Chromium 完整退出时间
     */
    protected function cooldownPause(): void
    {
        $seconds = max(0, (int) config('services.flaresolverr.cooldown_seconds', 1));
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    /**
     * 判断是否为目标站频率限制（避免误触发 FlareSolverr 基础设施熔断）
     */
    protected function looksLikeTargetRateLimit(string $message, int $solutionStatus): bool
    {
        if ($solutionStatus === 429) {
            return true;
        }

        $lower = strtolower($message);

        return str_contains($lower, '429')
            || str_contains($message, '1015')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'too many requests');
    }

    protected function failureResult(
        string $message,
        bool $circuitOpen = false,
        bool $backoff = false,
        bool $lockTimeout = false
    ): array {
        return [
            'ok'           => false,
            'status_code'  => 0,
            'data'         => [],
            'body'         => '',
            'message'      => $message,
            'elapsed'      => 0.0,
            'circuit_open' => $circuitOpen,
            'backoff'      => $backoff,
            'lock_timeout' => $lockTimeout,
            'rate_limited' => false,
        ];
    }

    protected function store()
    {
        return Cache::store('redis');
    }
}
