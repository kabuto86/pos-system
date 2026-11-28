<?php
// Ralat yang dijangka dari job: mesej sudah diterjemah, dengan kod HTTP.
// api/ menukarnya kepada JSON melalui Api::run(). Ralat lain = 500.

class JobException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 400,
        public readonly array $fields = []
    ) {
        parent::__construct($message, $status);
    }

    public static function notFound(): self
    {
        return new self(t('error.not_found'), 404);
    }

    public static function forbidden(?string $message = null): self
    {
        return new self($message ?? t('error.forbidden'), 403);
    }
}
