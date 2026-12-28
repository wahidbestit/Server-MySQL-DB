<?php
declare(strict_types=1);

namespace App;

/** Error API yang aman ditampilkan ke klien (tanpa detail internal sensitif). */
final class ApiError extends \RuntimeException
{
    public function __construct(
        string $message,
        private int $status = 400,
        private array $payload = []
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function payload(): array
    {
        return $this->payload;
    }

    public static function unauthorized(string $msg = 'Sesi tidak valid. Silakan masuk kembali.'): self
    {
        return new self($msg, 401);
    }

    public static function forbidden(string $msg = 'Akses ditolak.'): self
    {
        return new self($msg, 403);
    }

    public static function badRequest(string $msg, array $payload = []): self
    {
        return new self($msg, 400, $payload);
    }

    public static function notFound(string $msg): self
    {
        return new self($msg, 404);
    }

    public static function conflict(string $msg): self
    {
        return new self($msg, 409);
    }

    public static function error(string $msg, int $status = 500, array $payload = []): self
    {
        return new self($msg, $status, $payload);
    }
}
