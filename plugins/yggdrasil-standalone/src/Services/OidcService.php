<?php

namespace YggdrasilStandalone\Services;

use App\Services\Facades\Option;
use Illuminate\Support\Facades\Log;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use YggdrasilStandalone\Models\Profile;
use YggdrasilStandalone\Scope;

class OidcService
{
    protected Configuration $jwtConfig;
    protected string $issuer;

    public function __construct()
    {
        $this->issuer = rtrim(option('site_url'), '/');
        $this->jwtConfig = Configuration::forAsymmetricSigner(
            new Sha256(),
            InMemory::file(storage_path('oauth-private.key')),
            InMemory::file(storage_path('oauth-public.key'))
        );
    }

    public function getIssuer(): string
    {
        return $this->issuer;
    }

    public function getDiscoveryDocument(): array
    {
        $baseUrl = $this->issuer;

        return [
            'issuer' => $baseUrl,
            'authorization_endpoint' => $baseUrl.'/yggc/authorize',
            'device_authorization_endpoint' => $baseUrl.'/oauth/device_code',
            'token_endpoint' => $baseUrl.'/oauth/token',
            'userinfo_endpoint' => $baseUrl.'/yggc/userinfo',
            'jwks_uri' => $baseUrl.'/.well-known/jwks.json',
            'scopes_supported' => array_values(Scope::getAllScopes()),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'urn:ietf:params:oauth:grant-type:device_code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'claims_supported' => ['sub', 'nickname', 'picture', 'email', 'email_verified', 'selectedProfile', 'availableProfiles'],
        ];
    }

    public function getJwks(): array
    {
        $keyDetails = openssl_pkey_get_details(
            openssl_pkey_get_public(file_get_contents(storage_path('oauth-public.key')))
        );

        $jwk = [
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => hash('sha256', $keyDetails['key']),
            'n' => rtrim(base64_encode(strrev($keyDetails['rsa']['n'])), '='),
            'e' => rtrim(base64_encode(strrev($keyDetails['rsa']['e'])), '='),
        ];

        return ['keys' => [$jwk]];
    }

    public function generateIdToken($user, $clientId, $nonce = null, $accessToken = null): string
    {
        $now = new \DateTimeImmutable();

        $builder = $this->jwtConfig->builder()
            ->permittedFor($clientId)
            ->issuedBy($this->issuer)
            ->issuedAt($now)
            ->expiresAt($now->modify('+3600 seconds'))
            ->relatedTo(strval($user->uid))
            ->withClaim('auth_time', $now->getTimestamp());

        if ($nonce) {
            $builder = $builder->withClaim('nonce', $nonce);
        }

        if ($accessToken) {
            $builder = $builder->withClaim('at_hash', $this->computeAtHash($accessToken));
        }

        $token = $builder->getToken($this->jwtConfig->signer(), $this->jwtConfig->signingKey());

        Log::channel('ygg')->info("ID Token generated for user [{$user->uid}]");

        return $token->toString();
    }

    public function generateIdTokenWithProfile($user, $clientId, $nonce = null, $accessToken = null, ?string $selectedProfileUuid = null): string
    {
        $now = new \DateTimeImmutable();

        $builder = $this->jwtConfig->builder()
            ->permittedFor($clientId)
            ->issuedBy($this->issuer)
            ->issuedAt($now)
            ->expiresAt($now->modify('+3600 seconds'))
            ->relatedTo(strval($user->uid))
            ->withClaim('auth_time', $now->getTimestamp());

        if ($nonce) {
            $builder = $builder->withClaim('nonce', $nonce);
        }

        if ($accessToken) {
            $builder = $builder->withClaim('at_hash', $this->computeAtHash($accessToken));
        }

        if ($selectedProfileUuid) {
            $profile = Profile::createFromUuid($selectedProfileUuid);
            if ($profile) {
                $selectedProfileData = [
                    'id' => str_replace('-', '', $profile->uuid),
                    'name' => $profile->name,
                ];
                $builder = $builder->withClaim('selectedProfile', $selectedProfileData);
            }
        }

        $token = $builder->getToken($this->jwtConfig->signer(), $this->jwtConfig->signingKey());

        Log::channel('ygg')->info("ID Token generated for user [{$user->uid}]" . ($selectedProfileUuid ? " with profile [{$selectedProfileUuid}]" : ""));

        return $token->toString();
    }

    protected function computeAtHash(string $accessToken): string
    {
        $hashLen = 32;
        $bits = pack('H*', hash('sha256', $accessToken));

        return rtrim(base64_encode(substr($bits, 0, $hashLen / 2)), '=');
    }
}
