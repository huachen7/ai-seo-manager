<?php

namespace Tests\Unit;

use App\Domain\Seo\RuleEngine;
use PHPUnit\Framework\TestCase;

class RuleEngineTest extends TestCase
{
    public function test_missing_title_redirect_loop_and_duplicate_title(): void
    {
        $engine = new RuleEngine;
        $site = ['host' => 'example.com', 'prefer_https' => true, 'prefer_www' => false];
        $issues = $engine->evaluate($site, [
            [
                'url' => 'https://example.com/a',
                'http_status' => 200,
                'title' => '',
                'meta_description' => '这是一段足够长的描述，用来避免额外的描述长度问题干扰断言。',
                'h1' => ['页面甲'],
                'headings' => [['level' => 1, 'text' => '页面甲']],
                'canonical' => 'https://example.com/a',
                'word_count' => 400,
                'images' => [],
                'internal_links' => [],
                'important' => true,
                'in_sitemap' => true,
                'final_url' => 'https://example.com/a',
            ],
            [
                'url' => 'https://example.com/b',
                'http_status' => 200,
                'title' => '相同标题',
                'meta_description' => '这是一段足够长的描述，用来避免额外的描述长度问题干扰断言。',
                'h1' => ['相同标题'],
                'canonical' => 'https://example.com/b',
                'word_count' => 400,
                'in_sitemap' => true,
                'final_url' => 'https://example.com/b',
            ],
            [
                'url' => 'https://example.com/c',
                'http_status' => 200,
                'title' => '相同标题',
                'meta_description' => '另一段足够长的描述，用来避免额外的描述长度问题干扰断言。',
                'h1' => ['相同标题'],
                'canonical' => 'https://evil.example/c',
                'word_count' => 400,
                'in_sitemap' => true,
                'final_url' => 'https://example.com/c',
            ],
            [
                'url' => 'https://example.com/loop',
                'http_status' => 301,
                'redirect_chain' => [
                    'https://example.com/loop',
                    'https://example.com/loop-b',
                    'https://example.com/loop',
                ],
                'final_url' => 'https://example.com/loop',
            ],
            [
                'url' => 'https://example.com/missing',
                'http_status' => 404,
                'final_url' => 'https://example.com/missing',
            ],
        ]);

        $codes = array_column($issues, 'code');
        $this->assertContains('TITLE_MISSING', $codes);
        $this->assertContains('TITLE_DUPLICATE', $codes);
        $this->assertContains('CANONICAL_EXTERNAL', $codes);
        $this->assertContains('REDIRECT_LOOP', $codes);
        $this->assertContains('STATUS_404', $codes);
        $this->assertNotContains('TITLE_MISSING', array_column(array_filter($issues, fn ($issue) => $issue['url'] === 'https://example.com/loop'), 'code'));
    }
}
