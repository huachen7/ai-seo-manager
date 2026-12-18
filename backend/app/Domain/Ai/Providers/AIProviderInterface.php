<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

interface AIProviderInterface
{
    /** @param list<array{role: string, content: string}> $messages */
    public function chat(array $messages, array $options = []): array;

    public function testConnection(): array;
}
