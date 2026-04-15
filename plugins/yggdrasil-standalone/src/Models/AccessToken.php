<?php

namespace YggdrasilStandalone\Models;

use App\Models\User as BaseUser;
use App\Services\Facades\Option;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\RefreshTokenRepository;
use Laravel\Passport\Token;
use Laravel\Passport\TokenRepository;
use Lcobucci\Clock\SystemClock;
use Lcobucci\JWT;
use YggdrasilStandalone\Exceptions\Yggdrasil\ForbiddenOperationException;
use YggdrasilStandalone\Exceptions\Yggdrasil\IllegalArgumentException;
use YggdrasilStandalone\Scope;

class AccessToken
{
    public string $jwt;
    protected Token $passportToken;
    protected TokenRepository $tokenRepository;
    protected RefreshTokenRepository $refreshTokenRepository;
    protected JWT\Configuration $jwtConfig;
    protected JWT\Builder $builder;
    protected JWT\Parser $parser;
    protected JWT\Validator $validator;
    protected JWT\Token\Plain $jwtDecoded;
    public ?User $owner = null;
    public ?string $selectedProfile = null;

    public function __construct(string $jwt)
    {
        $this->tokenRepository = app(TokenRepository::class);
        $this->refreshTokenRepository = app(RefreshTokenRepository::class);

        $privateKeyPath = storage_path('oauth-private.key');
        $publicKeyPath = storage_path('oauth-public.key');

        if (!file_exists($privateKeyPath) || !file_exists($publicKeyPath)) {
            throw new ForbiddenOperationException('OAuth keys not found. Please run: php artisan passport:keys');
        }

        $this->jwtConfig = JWT\Configuration::forAsymmetricSigner(
            new JWT\Signer\Rsa\Sha256(),
            JWT\Signer\Key\InMemory::file($privateKeyPath),
            JWT\Signer\Key\InMemory::file($publicKeyPath)
        );

        $this->builder = $this->jwtConfig->builder();
        $this->parser = $this->jwtConfig->parser();
        $this->validator = $this->jwtConfig->validator();

        try {
            $this->jwtDecoded = $this->parser->parse($jwt);
            $this->validator->assert(
                $this->jwtDecoded,
                new JWT\Validation\Constraint\SignedWith($this->jwtConfig->signer(), $this->jwtConfig->verificationKey())
            );
        } catch (JWT\Exception) {
            throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.token.invalid'));
        }

        if (!$this->passportToken = $this->tokenRepository->find($this->jwtDecoded->claims()->get('jti'))) {
            throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.token.invalid'));
        }

        if ($this->passportToken->client_id != $this->jwtDecoded->claims()->get('aud')[0] || $this->passportToken->user_id != $this->jwtDecoded->claims()->get('sub')) {
            throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.token.invalid'));
        }

        $this->owner = User::where('uid', $this->passportToken->user_id)->first();
        if (empty($this->owner) || $this->owner->permission == User::BANNED) {
            throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.token.invalid'));
        }

        $this->owner->withAccessToken($this->passportToken);
        $this->owner->withYggdrasilToken($this);
        $this->selectedProfile = $this->jwtDecoded->claims()->get('selectedProfile');
        $this->jwt = $jwt;
    }

    public static function create(BaseUser $user, ?array $scopes = null): AccessToken
    {
        if ($scopes === null) {
            $scopes = [Scope::PROFILE_SELECT, Scope::SERVER_JOIN];
        }

        $token = $user->createToken('Yggdrasil Standalone', $scopes)->accessToken;

        return new AccessToken($token);
    }

    public function isRevoked(): bool
    {
        return $this->passportToken->revoked;
    }

    public function isExpired1(): bool
    {
        if (!$this->validator->validate(
            $this->jwtDecoded,
            new JWT\Validation\Constraint\ValidAt(new SystemClock(new \DateTimeZone(date_default_timezone_get())))
        )) {
            return true;
        }

        if ($this->passportToken->expires_at->isPast()) {
            return true;
        }

        return false;
    }

    public function isExpired2(): bool
    {
        return $this->isExpired1() && $this->passportToken->created_at->addSeconds(Option::get('ygg_token_expire_2'))->isPast();
    }

    private function hasScopesToJoinServer(): bool
    {
        return $this->can(Scope::PROFILE_READ) || $this->passportToken->can(Scope::PROFILE_SELECT);
    }

    private function isSelectedProfileValid(): bool
    {
        $profile = Profile::createFromUuid($this->selectedProfile);
        if (empty($profile)) {
            return false;
        }

        if ($profile->player->uid !== $this->owner->uid) {
            return false;
        }

        return true;
    }

    public function isValid(): bool
    {
        if ($this->isRevoked() || $this->isExpired1()) {
            return false;
        }

        if ($this->can(Scope::PROFILE_SELECT)) {
            if (empty($this->selectedProfile) || !$this->isSelectedProfileValid()) {
                return false;
            }

            $nameChangedAt = Cache::get("player-renamed-$this->selectedProfile");
            if (optional($nameChangedAt)->greaterThan($this->passportToken->created_at)) {
                return false;
            }
        }

        return true;
    }

    public function isRefreshable(): bool
    {
        if ($this->isRevoked() || $this->isExpired2()) {
            return false;
        }

        if (!empty($this->selectedProfile) && !$this->isSelectedProfileValid()) {
            return false;
        }

        if (!$this->hasScopesToJoinServer()) {
            return false;
        }

        return true;
    }

    public function refresh(?string $uuid = null): AccessToken
    {
        if (!$this->isRefreshable()) {
            throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.token.invalid'));
        }

        if (empty($uuid) && empty($this->selectedProfile)) {
            throw new IllegalArgumentException(trans('YggdrasilStandalone::exceptions.token.no-selected-profile'));
        }

        if (!empty($uuid)) {
            if (!empty($this->selectedProfile) && $this->selectedProfile !== $uuid) {
                throw new IllegalArgumentException(trans('YggdrasilStandalone::exceptions.player.not-match'));
            }

            $profile = Profile::createFromUuid($uuid);
            if (empty($profile) || $profile->uuid !== $uuid || $profile->player->uid !== $this->owner->uid) {
                throw new ForbiddenOperationException(trans('YggdrasilStandalone::exceptions.player.not-exist'));
            }
        }

        $selectedProfile = $this->selectedProfile ?? $uuid;

        $currentScopes = $this->passportToken->scopes ?? [];
        $newToken = AccessToken::create($this->owner, $currentScopes);

        $newTokenDecoded = $this->parser->parse($newToken->jwt);

        $this->builder->canOnlyBeUsedAfter($newTokenDecoded->claims()->get('nbf'))
            ->expiresAt($newTokenDecoded->claims()->get('exp'))
            ->identifiedBy($newTokenDecoded->claims()->get('jti'))
            ->issuedAt($newTokenDecoded->claims()->get('iat'))
            ->permittedFor($newTokenDecoded->claims()->get('aud')[0])
            ->relatedTo($newTokenDecoded->claims()->get('sub'));

        foreach ($newTokenDecoded->claims()->all() as $key => $value) {
            if (!in_array($key, JWT\Token\RegisteredClaims::ALL)) {
                $this->builder->withClaim($key, $value);
            }
        }

        $this->builder->withClaim('selectedProfile', $selectedProfile);

        return new AccessToken($this->builder->getToken($this->jwtConfig->signer(), $this->jwtConfig->signingKey())->toString());
    }

    public function revoke(): void
    {
        $this->passportToken->revoke();
        $this->refreshTokenRepository->revokeRefreshTokensByAccessTokenId($this->passportToken->id);
    }

    public function canJoinServer(): bool
    {
        if (!$this->isValid()) {
            return false;
        }

        if (!$this->hasScopesToJoinServer()) {
            return false;
        }

        return true;
    }

    public static function revokeAllForUser(BaseUser $user): void
    {
        $tokens = Token::where('user_id', $user->uid)->where([
            ['user_id', $user->uid],
            ['client_id', env('PASSPORT_PERSONAL_ACCESS_CLIENT_ID')],
            ['revoked', false],
            ['expires_at', '>', now()],
        ])->get();

        foreach ($tokens as $token) {
            $token->revoke();
        }
    }

    public function __call($method, $paramaters)
    {
        return $this->passportToken->{$method}(...$paramaters);
    }

    public function __get($name)
    {
        return $this->passportToken->{$name};
    }

    public function __isset($name)
    {
        return isset($this->passportToken->{$name});
    }
}
