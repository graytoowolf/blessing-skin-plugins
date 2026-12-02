<?php

namespace WeCom\Notify;

use Illuminate\Support\Facades\Cache;

/**
 * Fetches, caches and refreshes the WeCom access token.
 *
 * Caching keeps the number of gettoken calls low (qyapi limits those
 * aggressively) and the lock prevents concurrent requests from
 * refreshing the token at the same time.
 */
class TokenManager
{
    public const CACHE_KEY = 'wecom-notify.access_token';

    /** Refresh the token this many seconds before it actually expires. */
    public const REFRESH_MARGIN = 300;

    /** Lock timeout while a concurrent request is fetching a new token. */
    public const LOCK_SECONDS = 10;

    public function __construct(protected ?WeComClient $client = null)
    {
        $this->client ??= new WeComClient();
    }

    /**
     * @throws WeComClientException
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $cached = $this->getCachedToken();
        if (!$forceRefresh && $cached !== null) {
            return $cached;
        }

        return $this->refreshToken();
    }

    /**
     * @throws WeComClientException
     */
    public function getAccessTokenAndKeepFresh(): string
    {
        $cached = $this->getCachedToken();
        if ($cached !== null) {
            return $cached;
        }

        // Token is missing or close to expiry: refresh (with lock to deduplicate concurrent calls).
        return $this->refreshToken();
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function clear(): void
    {
        $this->forget();
    }

    /**
     * @throws WeComClientException
     */
    protected function refreshToken(): string
    {
        // Simple mutex: wait for at most LOCK_SECONDS for the lock owner to finish.
        $lock = Cache::lock('wecom-notify.token-refresh', self::LOCK_SECONDS);

        try {
            $acquired = $lock->block(self::LOCK_SECONDS);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $acquired = false;
        }

        if (!$acquired) {
            // Someone else is (or was) refreshing; try to read the fresh token.
            $cached = $this->getCachedToken();
            if ($cached !== null) {
                return $cached;
            }

            throw new WeComClientException('Timed out waiting for WeCom access token refresh', 504);
        }

        try {
            // Double-check after acquiring the lock.
            $cached = $this->getCachedToken();
            if ($cached !== null) {
                return $cached;
            }

            $corpId = (string) option('wecom-notify.corpid', '');
            $corpSecret = $this->decryptSecret();
            if ($corpId === '' || $corpSecret === '') {
                throw new WeComClientException('WeCom CorpID or Secret is not configured');
            }

            $result = $this->client->getAccessToken($corpId, $corpSecret);
            $expiresIn = max(60, $result['expires_in'] - self::REFRESH_MARGIN);

            Cache::put(self::CACHE_KEY, $result['access_token'], $expiresIn);

            return $result['access_token'];
        } finally {
            optional($lock)->release();
        }
    }

    protected function getCachedToken(): ?string
    {
        $token = Cache::get(self::CACHE_KEY);
        if (is_string($token) && $token !== '') {
            return $token;
        }

        return null;
    }

    protected function decryptSecret(): string
    {
        $encrypted = option('wecom-notify.corpsecret', null, true);
        if (!is_string($encrypted) || $encrypted === '') {
            return '';
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($encrypted);
        } catch (\Throwable $e) {
            throw new WeComClientException('Stored WeCom Secret could not be decrypted; please re-save the plugin settings');
        }
    }
}
