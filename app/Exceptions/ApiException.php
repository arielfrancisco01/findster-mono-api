<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Erro de negócio com mensagem em português; é convertido no envelope de erro da API.
 */
class ApiException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 400, private readonly array $errors = [])
    {
        parent::__construct($message);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public function render(): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->status, $this->errors);
    }
}
