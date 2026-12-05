<?php

namespace WeCom\Notify\Controllers;

use App\Services\OptionForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Option;
use WeCom\Notify\ApiKeyService;
use WeCom\Notify\TokenManager;
use WeCom\Notify\WeComClientException;

class SettingsController
{
    /** Form field id prefix (PHP converts dots in POST keys to underscores). */
    public const FIELD = 'wecom_notify_';

    public function render(Request $request, ApiKeyService $apiKeys)
    {
        if ($request->isMethod('post') && $request->input('action') === 'generate_key') {
            return $this->generateKey($apiKeys);
        }

        if ($request->isMethod('post') && $request->input('action') === 'reveal_key') {
            return $this->revealKey($apiKeys);
        }

        if ($request->isMethod('post') && $request->input('action') === 'test_send') {
            return $this->testSend($request);
        }

        if ($request->isMethod('post') && $request->input('option') === 'wecom-notify') {
            $this->save($request);

            return redirect()->to(url('admin/plugins/config/wecom-notify'))
                ->with('wecom-notify.saved', true);
        }

        $form = Option::form('wecom-notify', 'WeCom Notify', function (OptionForm $form) {
            $form->checkbox(self::FIELD.'enabled', trans('WeCom\Notify::config.enabled'))
                ->value(self::isChecked(option('wecom-notify.enabled', false)))
                ->label(trans('WeCom\Notify::config.enabled-label'));

            $form->text(self::FIELD.'corpid', trans('WeCom\Notify::config.corpid'))
                ->value((string) option('wecom-notify.corpid', ''))
                ->placeholder('ww1234567890abcdef');

            // Secret is never echoed back. Empty input = keep the stored one.
            $form->text(self::FIELD.'corpsecret', trans('WeCom\Notify::config.corpsecret'))
                ->value('')
                ->placeholder(trans('WeCom\Notify::config.secret-placeholder'));

            $form->text(self::FIELD.'agent_id', trans('WeCom\Notify::config.agent_id'))
                ->value((string) option('wecom-notify.agent_id', ''))
                ->placeholder('1000002');

            $form->text(self::FIELD.'default_touser', trans('WeCom\Notify::config.default_touser'))
                ->value((string) option('wecom-notify.default_touser', '@all'))
                ->placeholder('@all 或 zhangsan|lisi');

            $form->select(self::FIELD.'default_msgtype', trans('WeCom\Notify::config.default_msgtype'))
                ->option('text', 'text')
                ->option('markdown', 'markdown')
                ->option('textcard', 'textcard')
                ->value((string) option('wecom-notify.default_msgtype', 'text'));

            $form->text(self::FIELD.'timeout', trans('WeCom\Notify::config.timeout'))
                ->value((string) option('wecom-notify.timeout', 10));

            $form->checkbox(self::FIELD.'allow_all', trans('WeCom\Notify::config.allow_all'))
                ->value(self::isChecked(option('wecom-notify.allow_all', false)))
                ->label(trans('WeCom\Notify::config.allow_all-label'));
        })->type('primary');

        $generatedKey = $request->session()->get('wecom-notify.generated_key');
        $apiKey = $generatedKey ?? $request->session()->get('wecom-notify.revealed_key');
        $keyMask = $apiKeys->mask();
        $testResult = $request->session()->get('wecom-notify.test_result');
        $saved = $request->session()->get('wecom-notify.saved', false);

        return view('WeCom\Notify::settings', [
            'form' => $form,
            'apiKey' => $apiKey,
            'keyIsNew' => $generatedKey !== null,
            'keyMask' => $keyMask,
            'testResult' => $testResult,
            'saved' => $saved,
            'hasKey' => $apiKeys->hasKey(),
        ]);
    }

    /**
     * Persist the submitted settings. OptionForm::handle() is not used because
     * PHP rewrites dots in POST field names to underscores.
     */
    protected function save(Request $request): void
    {
        $field = self::FIELD;

        Option::set('wecom-notify.enabled', $request->has($field.'enabled') ? 'true' : 'false');
        Option::set('wecom-notify.allow_all', $request->has($field.'allow_all') ? 'true' : 'false');
        Option::set('wecom-notify.corpid', trim((string) $request->input($field.'corpid', '')));
        Option::set('wecom-notify.agent_id', (int) $request->input($field.'agent_id', 0));
        Option::set('wecom-notify.default_touser', trim((string) $request->input($field.'default_touser', '@all')) ?: '@all');

        $msgtype = (string) $request->input($field.'default_msgtype', 'text');
        Option::set('wecom-notify.default_msgtype', in_array($msgtype, ['text', 'markdown', 'textcard'], true) ? $msgtype : 'text');

        $timeout = (int) $request->input($field.'timeout', 10);
        Option::set('wecom-notify.timeout', max(1, min(60, $timeout)));

        // Empty secret = keep the stored one.
        $secret = trim((string) $request->input($field.'corpsecret', ''));
        if ($secret !== '') {
            Option::set('wecom-notify.corpsecret', Crypt::encryptString($secret));
        }

        // Credentials may have changed: drop the cached access token.
        try {
            app(TokenManager::class)->forget();
        } catch (\Throwable $e) {
            // cache driver without lock support etc. - non-fatal
        }
    }

    /**
     * Interpret a stored option value as a boolean checkbox state.
     * Stored values may be 'true'/'false' strings, '1'/'0', or real booleans.
     */
    protected static function isChecked($value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function generateKey(ApiKeyService $apiKeys)
    {
        $key = $apiKeys->generate();

        return redirect()->to(url('admin/plugins/config/wecom-notify'))
            ->with('wecom-notify.generated_key', $key);
    }

    /**
     * Show the existing key again. The key is stored encrypted (not
     * hashed) precisely so it can be re-displayed to the admin — it
     * is used by several external programs and losing it must not
     * force a rotation.
     */
    protected function revealKey(ApiKeyService $apiKeys)
    {
        $key = $apiKeys->plaintext();

        if ($key === null) {
            return redirect()->to(url('admin/plugins/config/wecom-notify'))
                ->with('wecom-notify.revealed_key', '');
        }

        return redirect()->to(url('admin/plugins/config/wecom-notify'))
            ->with('wecom-notify.revealed_key', $key);
    }

    protected function testSend(Request $request)
    {
        $result = ['success' => false, 'message' => ''];

        try {
            $tokens = app(TokenManager::class);
            $tokens->getAccessToken();
            $result = ['success' => true, 'message' => trans('WeCom\Notify::config.test-ok')];
        } catch (WeComClientException $e) {
            $detail = $e->getErrcode() !== null ? "（errcode={$e->getErrcode()}，{$e->getErrmsg()}）" : '';
            $result = ['success' => false, 'message' => trans('WeCom\Notify::config.test-fail').$detail];
        } catch (\Throwable $e) {
            $result = ['success' => false, 'message' => trans('WeCom\Notify::config.test-fail').'（'.$e->getMessage().'）'];
        }

        return redirect()->to(url('admin/plugins/config/wecom-notify'))
            ->with('wecom-notify.test_result', $result);
    }
}
