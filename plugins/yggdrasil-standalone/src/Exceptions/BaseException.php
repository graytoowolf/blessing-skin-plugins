<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

abstract class BaseException extends \Exception
{
    protected string $error;
    protected string $error_description;
    protected int $statusCode;

    public function __construct(string $error_description)
    {
        parent::__construct($error_description);
        $this->error_description = $error_description;
    }

    abstract public function render(): Response|JsonResponse;

    public function report(): bool
    {
        return true;
    }
}
