<?php

namespace WeCom\Notify\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WeCom\Notify\ApiKeyService;
use WeCom\Notify\MessageSender;
use WeCom\Notify\MessageValidator;
use WeCom\Notify\Response;
use WeCom\Notify\WeComClientException;

/**
 * GET & POST /api/wecom/send share this single controller:
 * both are normalized into one parameter array, validated by the
 * same validator and dispatched through the same MessageSender.
 */
class NotifyController
{
    public function send(Request $request, MessageValidator $validator, MessageSender $sender, ApiKeyService $apiKeys): JsonResponse
    {
        if (!filter_var(option('wecom-notify.enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return Response::error(403, trans('WeCom\Notify::general.errors.disabled'), 403);
        }

        $key = $this->extractApiKey($request);
        if ($key === null || $key === '') {
            return Response::error(401, trans('WeCom\Notify::general.errors.missing-key'), 401);
        }

        if (!$apiKeys->verify($key)) {
            return Response::error(401, trans('WeCom\Notify::general.errors.invalid-key'), 401);
        }

        if ($request->isMethod('post')) {
            if ($request->header('CONTENT_LENGTH', 0) > MessageValidator::MAX_BODY_BYTES) {
                return Response::error(413, trans('WeCom\Notify::general.errors.too-large'), 413);
            }

            if (strlen((string) $request->getContent()) > MessageValidator::MAX_BODY_BYTES) {
                return Response::error(413, trans('WeCom\Notify::general.errors.too-large'), 413);
            }

            $data = $this->parseJsonBody($request);
            if ($data === null) {
                return Response::error(400, trans('WeCom\Notify::general.errors.invalid-json'), 400);
            }
        } else {
            $data = $request->query();
        }

        $data = $this->normalize($data);

        $errors = $validator->validate($data);
        if ($errors !== []) {
            return Response::error(400, implode('; ', $errors), 400);
        }

        try {
            $result = $sender->send($data);
        } catch (WeComClientException $e) {
            return Response::error(
                $e->getHttpStatus(),
                $e->getMessage(),
                $e->getHttpStatus(),
                $e->toArray() ?: null,
            );
        }

        return Response::success(trans('WeCom\Notify::general.sent'), $result ?: null);
    }

    public function health(ApiKeyService $apiKeys): JsonResponse
    {
        $enabled = filter_var(option('wecom-notify.enabled', false), FILTER_VALIDATE_BOOLEAN);
        $configured = $enabled
            && option('wecom-notify.corpid') !== null
            && option('wecom-notify.corpsecret', null, true) !== null
            && (int) option('wecom-notify.agent_id', 0) > 0
            && $apiKeys->hasKey();

        return Response::make(0, 'ok', [
            'plugin' => 'wecom-notify',
            'enabled' => $enabled,
            'configured' => $configured,
        ]);
    }

    /**
     * Authorization: Bearer <key> header first; fall back to the
     * `key` query parameter only for GET-style compatibility.
     */
    protected function extractApiKey(Request $request): ?string
    {
        $header = $request->bearerToken();
        if (is_string($header) && $header !== '') {
            return trim($header);
        }

        $queryKey = $request->input('key');
        if (is_string($queryKey) && $queryKey !== '') {
            return trim($queryKey);
        }

        return null;
    }

    protected function parseJsonBody(Request $request): ?array
    {
        $contentType = strtolower((string) $request->header('CONTENT_TYPE', ''));
        if ($contentType !== '' && !str_contains($contentType, 'json')) {
            $body = trim((string) $request->getContent());
            if ($body === '') {
                return [];
            }
        }

        $body = trim((string) $request->getContent());
        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return null;
        }

        return $decoded;
    }

    protected function normalize(array $data): array
    {
        // Only ever pick fields we own; everything else (including
        // corpid/agentid/access_token attempts) is discarded here.
        $allowed = ['msgtype', 'content', 'touser', 'title', 'description', 'url', 'btntxt'];
        $clean = [];
        foreach ($allowed as $field) {
            if (isset($data[$field]) && $data[$field] !== null) {
                $clean[$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        $data = $clean;

        if (empty($data['msgtype'])) {
            $data['msgtype'] = (string) option('wecom-notify.default_msgtype', 'text');
        }

        if (!isset($data['touser']) || $data['touser'] === '') {
            $data['touser'] = (string) option('wecom-notify.default_touser', '@all');
        }

        return $data;
    }
}
