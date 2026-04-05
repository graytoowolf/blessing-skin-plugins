<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil;

class ForbiddenOperationException extends YggdrasilException
{
    protected string $error = 'ForbiddenOperationException';
    protected string $error_description = 'Operation forbidden';
    protected int $statusCode = 403;
}
