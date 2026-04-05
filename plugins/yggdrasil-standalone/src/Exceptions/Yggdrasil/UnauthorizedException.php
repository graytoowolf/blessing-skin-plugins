<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil;

class UnauthorizedException extends YggdrasilException
{
    protected string $error = 'Unauthorized';
    protected string $error_description = 'Unauthorized access';
    protected int $statusCode = 401;
}
