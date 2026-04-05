<?php

namespace LittleSkin\YggdrasilStandalone;

class Scope
{
    public const OPENID = 'openid';
    public const PROFILE = 'profile';
    public const EMAIL = 'email';
    public const OFFLINE_ACCESS = 'offline_access';
    public const PROFILE_READ = 'Yggdrasil.PlayerProfiles.Read';
    public const PROFILE_SELECT = 'Yggdrasil.PlayerProfiles.Select';
    public const SERVER_JOIN = 'Yggdrasil.Server.Join';

    public static function getAllScopes(): array
    {
        return (new \ReflectionClass(self::class))->getConstants();
    }
}
