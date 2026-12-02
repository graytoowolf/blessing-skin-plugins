<?php

namespace WeCom\Notify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP wrapper around the qyapi.weixin.qq.com endpoints.
 */
class WeComClient
{
    public const BASE_URL = 'https://qyapi.weixin.qq.com/cgi-bin';

    protected int $timeout;

    public function __construct(?int $timeout = null)
    {
        $this->timeout = $timeout ?? (int) option('wecom-notify.timeout', 10);
        if ($this->timeout < 1 || $this->timeout > 60) {
            $this->timeout = 10;
        }
    }

    /**
     * @return array{access_token: string, expires_in: int} parsed response body
     *
     * @throws WeComClientException
     */
    public function getAccessToken(string $corpId, string $corpSecret): array
    {
        $result = $this->request('GET', self::BASE_URL.'/gettoken', [
            'corpid' => $corpId,
            'corpsecret' => $corpSecret,
        ]);

        return [
            'access_token' => $result['access_token'],
            'expires_in' => (int) $result['expires_in'],
        ];
    }

    /**
     * @param  array  $payload  complete message payload (touser/msgtype/agentid/...)
     * @return array parsed response body, contains msgid on success
     *
     * @throws WeComClientException
     */
    public function sendMessage(string $accessToken, array $payload): array
    {
        return $this->request('POST', self::BASE_URL.'/message/send?access_token='.urlencode($accessToken), null, $payload);
    }

    /**
     * @param  array|null  $query
     * @param  array|null  $json
     * @return array parsed response body
     *
     * @throws WeComClientException
     */
    protected function request(string $method, string $url, ?array $query = null, ?array $json = null): array
    {
        try {
            $request = Http::timeout($this->timeout)->connectTimeout(min($this->timeout, 10));

            $response = $method === 'GET'
                ? $request->get($url, $query ?? [])
                : $request->withHeaders(['Accept' => 'application/json'])->post($url, $json ?? []);
        } catch (ConnectionException $e) {
            throw new WeComClientException(
                'Connection to WeCom API failed: timeout or unreachable',
                504,
                null,
                null,
                WeComClientException::RETRY_NONE,
            );
        } catch (\Throwable $e) {
            throw new WeComClientException('Unexpected error while calling WeCom API');
        }

        // A transport-level error means the request (probably) never reached qyapi.
        if (!$response->successful()) {
            throw new WeComClientException("WeCom API responded with HTTP {$response->status()}");
        }

        $body = $response->json();
        if (!is_array($body)) {
            throw new WeComClientException('WeCom API returned a non-JSON response');
        }

        // qyapi almost always answers 200; business failures are signalled by errcode.
        $errcode = $body['errcode'] ?? null;
        if ($errcode !== 0) {
            throw new WeComClientException(
                'WeCom API business error',
                502,
                $errcode !== null ? (int) $errcode : null,
                (string) ($body['errmsg'] ?? ''),
                $this->isTokenError($errcode) ? WeComClientException::RETRY_REFRESH_TOKEN : WeComClientException::RETRY_NONE,
            );
        }

        return $body;
    }

    protected function isTokenError($errcode): bool
    {
        // 40014: invalid access_token; 42001: access_token expired
        return in_array($errcode, [40014, 42001], true);
    }
}
