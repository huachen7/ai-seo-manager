<?php

declare(strict_types=1);

namespace App\Domain\Ai;

/** Wraps untrusted page text so it cannot sit in the system role. */
final class PromptGuard
{
    public static function wrap(string $text, int $siteId, string $url, int $max = 4000): string
    {
        $text = mb_substr($text, 0, $max);
        $text = str_replace(['<<<UNTRUSTED_PAGE_CONTENT', '<<<END_UNTRUSTED_PAGE_CONTENT'], '', $text);

        return "<<<UNTRUSTED_PAGE_CONTENT site_id={$siteId} url={$url}>>>\n{$text}\n<<<END_UNTRUSTED_PAGE_CONTENT>>>";
    }
}
