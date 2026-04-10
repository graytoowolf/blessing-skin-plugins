<?php

namespace LittleSkin\YggdrasilStandalone\Controllers;

use App\Services\Facades\Option;
use App\Services\Hook;
use App\Services\OptionForm;
use App\Services\PluginManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil\IllegalArgumentException;
use LittleSkin\YggdrasilStandalone\Services\OidcService;

class ConfigController extends Controller
{
    private ClientRepository $clientRepository;

    public function __construct(
        ClientRepository $clientRepository,
        protected OidcService $oidcService
    ) {
        $this->clientRepository = $clientRepository;
    }

    public function render(): View
    {
        $commonForm = Option::form('common', trans('LittleSkin\\YggdrasilStandalone::config.common.title'), function (OptionForm $form) {
            $form->select('ygg_uuid_algorithm', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_uuid_algorithm.title'))
                ->option('v3', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_uuid_algorithm.v3'))
                ->option('v4', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_uuid_algorithm.v4'))
                ->hint(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_uuid_algorithm.hint'));
            $form->text('ygg_token_expire_1', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_token_expire_1.title'));
            $form->text('ygg_token_expire_2', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_token_expire_2.title'))
                ->description(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_token_expire_2.description'));
            $form->text('ygg_tokens_limit', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_tokens_limit.title'))
                ->description(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_tokens_limit.description'));
            $form->text('ygg_rate_limit', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_rate_limit.title'))
                ->hint(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_rate_limit.hint'));
            $form->text('ygg_skin_domain', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_skin_domain.title'))
                ->description(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_skin_domain.description'));
            $form->text('ygg_search_profile_max', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_search_profile_max.title'))
                ->hint(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_search_profile_max.hint'));
            $form->checkbox('ygg_show_config_section', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_show_config_section.title'))
                ->label(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_show_config_section.label'));
            $form->checkbox('ygg_enable_ali', trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_enable_ali.title'))
                ->label(trans('LittleSkin\\YggdrasilStandalone::config.common.ygg_enable_ali.label'));
        })->handle();

        $keypairForm = Option::form('keypair', trans('LittleSkin\\YggdrasilStandalone::config.keypair.title'), function (OptionForm $form) {
            $form->textarea('ygg_private_key', trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.title'))
                ->rows(10)
                ->hint(trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.hint'));
        })->renderWithOutSubmitButton()->addButton([
            'style' => 'success',
            'name' => 'generate-key',
            'text' => trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.generate'),
        ])->addButton([
            'style' => 'primary',
            'type' => 'submit',
            'name' => 'submit-key',
            'text' => trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.submit'),
        ])->addMessage(trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.message'))->handle();

        if (openssl_pkey_get_private(option('ygg_private_key'))) {
            $keypairForm->addMessage(trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.valid'), 'success');
        } else {
            $keypairForm->addMessage(trans('LittleSkin\\YggdrasilStandalone::config.keypair.ygg_private_key.invalid'), 'danger');
        }

        $oidcForm = Option::form('oidc', 'OpenID Connect (内嵌)', function (OptionForm $form) {
            $form->checkbox('ygg_disable_authserver', trans('LittleSkin\\YggdrasilStandalone::config.oidc.disable_authserver.title'))
                ->hint(trans('LittleSkin\\YggdrasilStandalone::config.oidc.disable_authserver.hint'))
                ->label(trans('LittleSkin\\YggdrasilStandalone::config.oidc.disable_authserver.label'))
                ->description(trans('LittleSkin\\YggdrasilStandalone::config.oidc.disable_authserver.description'));
        })->handle();

        $client = $this->clientRepository->find(env('PASSPORT_PERSONAL_ACCESS_CLIENT_ID'));

        if (!option('ygg_disable_authserver') && empty($client)) {
            $oidcForm->addMessage(trans('LittleSkin\\YggdrasilStandalone::config.oidc.empty-client-id'), 'danger');
        } elseif (!$client?->firstParty()) {
            $oidcForm->addMessage(trans('LittleSkin\\YggdrasilStandalone::config.oidc.invalid-client-id'), 'danger');
        }

        Hook::addScriptFileToPage(plugin('yggdrasil-standalone')->assets('config.js'));

        return view('LittleSkin\\YggdrasilStandalone::config', [
            'forms' => ['common' => $commonForm, 'keypair' => $keypairForm, 'oidc' => $oidcForm],
        ]);
    }

    public function hello(Request $request, PluginManager $pluginManager): JsonResponse
    {
        $extra = option('ygg_skin_domain') === '' ? [] : explode(',', option('ygg_skin_domain'));
        $skinDomains = array_map('trim', array_values(array_unique(array_merge($extra, [
            parse_url(option('site_url'), PHP_URL_HOST),
            $request->getHost(),
        ]))));

        try {
            $signaturePublickey = $this->getPrivateKey();
        } catch (\Exception $e) {
            $signaturePublickey = '';
        }

        $plugin = plugin('yggdrasil-standalone');
        $result = [
            'meta' => [
                'serverName' => option_localized('site_name'),
                'implementationName' => 'Yggdrasil Standalone for Blessing Skin',
                'implementationVersion' => $plugin ? $plugin->version : '1.0.0',
                'links' => [
                    'homepage' => url('/'),
                ],
            ],
            'skinDomains' => $skinDomains,
            'signaturePublickey' => $signaturePublickey,
        ];

        if (!optional($pluginManager->get('disable-registration'))->isEnabled()) {
            $result['meta']['links']['register'] = url('auth/register');
        }

        if (!option('ygg_disable_authserver')) {
            $result['meta']['feature.non_email_login'] = true;
        }

        $result['meta']['feature.openid_configuration_url'] = url('.well-known/openid-configuration');

        return json($result);
    }

    public function logPage(): View
    {
        $logs = DB::table('ygg_log')->orderByDesc('time')->paginate(10);
        $actions = trans('LittleSkin\\YggdrasilStandalone::log.actions');

        return view('LittleSkin\\YggdrasilStandalone::log', ['logs' => $logs, 'actions' => $actions]);
    }

    public function generate(): JsonResponse
    {
        try {
            return json([
                'code' => 0,
                'key' => ygg_generate_rsa_keys()['private'],
            ]);
        } catch (\Exception $e) {
            return json('Error: '.$e->getMessage(), 1);
        }
    }

    public function getPublicKeys(): JsonResponse
    {
        $keyData = $this->getPrivateKey();

        $publicKeyBase64 = str_replace(
            ['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n"],
            '',
            $keyData
        );

        $result = [
            'profilePropertyKeys' => [['publicKey' => $publicKeyBase64]],
            'playerCertificateKeys' => [['publicKey' => $publicKeyBase64]],
        ];

        return json($result);
    }

    public function getPrivateKey(): string
    {
        $privateKey = openssl_pkey_get_private(option('ygg_private_key'));

        if (!$privateKey) {
            throw new IllegalArgumentException(trans('LittleSkin\\YggdrasilStandalone::config.rsa.invalid'));
        }

        $keyData = openssl_pkey_get_details($privateKey);

        if ($keyData['bits'] < 4096) {
            throw new IllegalArgumentException(trans('LittleSkin\\YggdrasilStandalone::config.rsa.length'));
        }

        return $keyData['key'];
    }
}
