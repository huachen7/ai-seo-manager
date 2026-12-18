<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

final class SignedEnvelope
{
    public function __construct(private readonly string $secret) {}

    public function sign(array $message): array
    {
        unset($message['signature']);
        $message['signature'] = hash_hmac('sha256', self::canonicalize($message), $this->secret);

        return $message;
    }

    public function verify(array $message): bool
    {
        $given = (string) ($message['signature'] ?? '');
        unset($message['signature']);
        if ($given === '' || $this->secret === '') {
            return false;
        }
        $calc = hash_hmac('sha256', self::canonicalize($message), $this->secret);

        return hash_equals($calc, $given);
    }

    public static function canonicalize(mixed $data): string
    {
        if (is_array($data)) {
            if (array_is_list($data)) {
                return '['.implode(',', array_map(self::canonicalize(...), $data)).']';
            }
            ksort($data);
            $parts = [];
            foreach ($data as $key => $value) {
                $parts[] = json_encode((string) $key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    .':'.self::canonicalize($value);
            }

            return '{'.implode(',', $parts).'}';
        }

        if (is_bool($data)) {
            return $data ? 'true' : 'false';
        }
        if ($data === null) {
            return 'null';
        }
        if (is_int($data)) {
            return (string) $data;
        }
        if (is_float($data)) {
            return json_encode($data) ?: '0';
        }

        return json_encode((string) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '""';
    }
}
