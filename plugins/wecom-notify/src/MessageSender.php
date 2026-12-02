<?php

namespace WeCom\Notify;

/**
 * Builds the qyapi message payload and sends it via WeComClient,
 * including a single token-refresh retry on token errors.
 */
class MessageSender
{
    public function __construct(
        protected ?TokenManager $tokens = null,
        protected ?WeComClient $client = null,
    ) {
        $this->tokens ??= new TokenManager();
        $this->client ??= new WeComClient();
    }

    /**
     * @param  array  $data  validated & normalized request data
     * @return array{msgid?: string} data returned by WeCom
     *
     * @throws WeComClientException
     */
    public function send(array $data): array
    {
        $payload = $this->buildPayload($data);
        $token = $this->tokens->getAccessToken();

        try {
            $result = $this->client->sendMessage($token, $payload);
        } catch (WeComClientException $e) {
            if ($e->shouldRefreshToken()) {
                // Token reported invalid/expired: refresh once and retry exactly one time.
                $token = $this->tokens->getAccessToken(true);
                $result = $this->client->sendMessage($token, $payload);
            } else {
                throw $e;
            }
        }

        $out = [];
        if (isset($result['msgid'])) {
            $out['msgid'] = (string) $result['msgid'];
        }

        return $out;
    }

    protected function buildPayload(array $data): array
    {
        $agentId = (int) option('wecom-notify.agent_id', 0);

        $payload = [
            'touser' => (string) ($data['touser'] ?? ''),
            'msgtype' => (string) ($data['msgtype'] ?? 'text'),
            'agentid' => $agentId,
        ];

        switch ($payload['msgtype']) {
            case 'text':
                $payload['text'] = ['content' => (string) ($data['content'] ?? '')];

                break;

            case 'markdown':
                $payload['markdown'] = ['content' => (string) ($data['content'] ?? '')];

                break;

            case 'textcard':
                $textcard = [
                    'title' => (string) $data['title'],
                    'description' => (string) $data['description'],
                    'url' => (string) $data['url'],
                ];
                if (!empty($data['btntxt'])) {
                    $textcard['btntxt'] = (string) $data['btntxt'];
                }
                $payload['textcard'] = $textcard;

                break;
        }

        return $payload;
    }
}
