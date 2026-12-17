<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Business days from calendario-api (calendar=banking by default, or a
 * calendar of the store's own, e.g. with a state or a local closure).
 *
 * Answers are cached for a day and revalidated with If-None-Match after
 * that (304 renews them). Calls time out fast; when the service is down,
 * refuses the key or answers something unexpected, the local banking
 * calendar answers instead and a warning is logged, so checkout and order
 * expiry never depend on the service being up.
 */
final class CalendarioApiBusinessDays implements BusinessDays
{
    private const FRESH_SECONDS = 86_400;

    private const KEEP_SECONDS = 7 * 86_400;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly BusinessDays $fallback,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $calendar = 'banking',
        private readonly int $timeoutSeconds = 2,
    ) {}

    /**
     * @param  array<string, mixed>  $config  calendar.drivers.calendario-api
     */
    public static function fromConfig(HttpFactory $http, Cache $cache, array $config): self
    {
        foreach (['url' => 'CALENDARIO_API_URL', 'key' => 'CALENDARIO_API_KEY'] as $field => $env) {
            if (trim((string) ($config[$field] ?? '')) === '') {
                throw new InvalidArgumentException("HOLIDAY_DRIVER=calendario-api requires {$env}.");
            }
        }

        return new self(
            $http,
            $cache,
            new LocalBusinessDays,
            rtrim((string) $config['url'], '/'),
            (string) $config['key'],
            trim((string) ($config['calendar'] ?? '')) ?: 'banking',
            max(1, (int) ($config['timeout'] ?? 2)),
        );
    }

    public function isBusinessDay(CarbonInterface $date): bool
    {
        $answer = $this->query('/v1/business-days/check', ['date' => self::date($date)]);
        $business = $answer['business_day'] ?? null;

        if (is_bool($business)) {
            return $business;
        }

        return $this->fallback('check', fn (): bool => $this->fallback->isBusinessDay($date));
    }

    public function nextBusinessDay(CarbonInterface $date): CarbonImmutable
    {
        return $this->dateFrom(
            $this->query('/v1/business-days/adjust', ['date' => self::date($date), 'rule' => 'following']),
            'adjust',
            fn (): CarbonImmutable => $this->fallback->nextBusinessDay($date),
        );
    }

    public function add(CarbonInterface $date, int $days): CarbonImmutable
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Only forward business days are supported.');
        }

        return $this->dateFrom(
            $this->query('/v1/business-days/add', ['date' => self::date($date), 'days' => $days]),
            'add',
            fn (): CarbonImmutable => $this->fallback->add($date, $days),
        );
    }

    /**
     * @param  array<string, mixed>|null  $answer
     * @param  callable(): CarbonImmutable  $local
     */
    private function dateFrom(?array $answer, string $operation, callable $local): CarbonImmutable
    {
        $result = $answer['result'] ?? null;

        if (is_string($result) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $result) === 1) {
            return CarbonImmutable::parse($result, self::TIMEZONE);
        }

        return $this->fallback($operation, $local);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $local
     * @return T
     */
    private function fallback(string $operation, callable $local): mixed
    {
        Log::warning('calendario-api unavailable; using the local banking calendar.', ['operation' => $operation]);

        return $local();
    }

    /**
     * The decoded answer, from the cache while fresh, revalidated by ETag
     * after that, or null when the service could not answer.
     *
     * @param  array<string, string|int>  $params
     * @return array<string, mixed>|null
     */
    private function query(string $path, array $params): ?array
    {
        $params['calendar'] = $this->calendar;
        ksort($params);
        $key = 'calendario-api:'.sha1($this->baseUrl.$path.'?'.http_build_query($params));

        /** @var array{etag: string|null, body: array<string, mixed>, at: int}|null $cached */
        $cached = $this->cache->get($key);

        if ($cached !== null && CarbonImmutable::now()->getTimestamp() - $cached['at'] < self::FRESH_SECONDS) {
            return $cached['body'];
        }

        try {
            $request = $this->http->baseUrl($this->baseUrl)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->connectTimeout($this->timeoutSeconds);

            if ($cached !== null && $cached['etag'] !== null) {
                $request = $request->withHeaders(['If-None-Match' => $cached['etag']]);
            }

            $response = $request->get($path, $params);
        } catch (Throwable $e) {
            Log::warning('calendario-api unreachable.', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->status() === 304 && $cached !== null) {
            $this->remember($key, $cached['etag'], $cached['body']);

            return $cached['body'];
        }

        if (! $response->successful() || ! is_array($response->json())) {
            Log::warning('calendario-api refused the request.', [
                'path' => $path,
                'status' => $response->status(),
                'code' => $response->json('code'),
            ]);

            return null;
        }

        /** @var array<string, mixed> $body */
        $body = $response->json();
        $this->remember($key, self::etag($response), $body);

        return $body;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function remember(string $key, ?string $etag, array $body): void
    {
        $this->cache->put($key, ['etag' => $etag, 'body' => $body, 'at' => CarbonImmutable::now()->getTimestamp()], self::KEEP_SECONDS);
    }

    private static function etag(Response $response): ?string
    {
        $etag = $response->header('ETag');

        return $etag === '' ? null : $etag;
    }

    private static function date(CarbonInterface $date): string
    {
        return $date->copy()->setTimezone(self::TIMEZONE)->toDateString();
    }
}
