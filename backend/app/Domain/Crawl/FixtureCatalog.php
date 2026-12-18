<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

use RuntimeException;

final class FixtureCatalog
{
    public static function path(): string
    {
        foreach ([
            base_path('fixtures/demo-site/pages.json'),
            dirname(base_path()).'/fixtures/demo-site/pages.json',
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        throw new RuntimeException('缺少 fixtures/demo-site/pages.json');
    }

    /** @return array<string, mixed> */
    public static function load(): array
    {
        $decoded = json_decode((string) file_get_contents(self::path()), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('演示夹具 JSON 无法解析');
        }

        return $decoded;
    }
}
