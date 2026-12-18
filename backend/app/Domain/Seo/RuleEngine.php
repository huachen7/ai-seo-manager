<?php

declare(strict_types=1);

namespace App\Domain\Seo;

/**
 * Deterministic technical SEO checks. This class never calls a model.
 */
final class RuleEngine
{
    /** @param array<string, int|float> $thresholds */
    public function __construct(private array $thresholds = [])
    {
        $this->thresholds = array_merge(self::defaults(), $thresholds);
    }

    /** @return array<string, int|float> */
    public static function defaults(): array
    {
        return [
            'title_min' => 15,
            'title_max' => 60,
            'desc_min' => 50,
            'desc_max' => 160,
            'thin_words' => 150,
            'redirect_chain_max' => 3,
            'depth_max' => 4,
            'important_min_inlinks' => 2,
        ];
    }

    /**
     * @param array<string, mixed> $site
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    public function evaluate(array $site, array $pages): array
    {
        $pages = $this->annotateLinks($pages);
        $titles = [];
        $descs = [];
        foreach ($pages as $page) {
            if ((int) ($page['http_status'] ?? 0) !== 200) {
                continue;
            }
            $title = $this->normText($page['title'] ?? null);
            $desc = $this->normText($page['meta_description'] ?? null);
            if ($title !== '') {
                $titles[$title][] = (string) $page['url'];
            }
            if ($desc !== '') {
                $descs[$desc][] = (string) $page['url'];
            }
        }

        $issues = [];
        foreach ($pages as $page) {
            foreach ($this->pageIssues($site, $page, $titles, $descs, $pages) as $issue) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    /**
     * @param list<array<string, mixed>> $issues
     * @return array{score: int|null, modules: array<string, mixed>, issue_count: int}
     */
    public function score(array $issues): array
    {
        $weights = [
            'indexability' => 25,
            'basic' => 20,
            'content' => 20,
            'links' => 15,
            'schema' => 10,
        ];
        $deduct = ['critical' => 40, 'high' => 25, 'medium' => 12, 'low' => 5, 'notice' => 0];
        $modules = [];
        foreach ($weights as $name => $weight) {
            $penalty = 0;
            foreach ($issues as $issue) {
                if (($issue['module'] ?? '') !== $name) {
                    continue;
                }
                $penalty += $deduct[$issue['severity'] ?? 'low'] ?? 0;
            }
            $modules[$name] = [
                'score' => max(0, 100 - $penalty),
                'weight' => $weight,
                'status' => 'scored',
            ];
        }
        $modules['performance'] = [
            'score' => null,
            'weight' => 10,
            'status' => 'not_connected',
            'note' => '未接入 PageSpeed，性能分不计入总分，也不使用占位数字。',
        ];

        $weighted = 0;
        $weightSum = 0;
        foreach ($modules as $module) {
            if ($module['status'] !== 'scored' || $module['score'] === null) {
                continue;
            }
            $weighted += $module['score'] * $module['weight'];
            $weightSum += $module['weight'];
        }

        return [
            'score' => $weightSum > 0 ? (int) round($weighted / $weightSum) : null,
            'modules' => $modules,
            'issue_count' => count($issues),
        ];
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function annotateLinks(array $pages): array
    {
        $index = [];
        foreach ($pages as $i => $page) {
            $index[$this->normUrl((string) $page['url'])] = $i;
            if (! empty($page['final_url'])) {
                $index[$this->normUrl((string) $page['final_url'])] = $i;
            }
        }
        $counts = array_fill(0, count($pages), 0);
        foreach ($pages as $page) {
            $self = $this->normUrl((string) $page['url']);
            foreach ($page['internal_links'] ?? [] as $link) {
                if (! is_array($link)) {
                    continue;
                }
                $href = $this->normUrl((string) ($link['href'] ?? ''));
                if ($href === '' || $href === $self || ! isset($index[$href])) {
                    continue;
                }
                $counts[$index[$href]]++;
            }
        }
        foreach ($pages as $i => $page) {
            $pages[$i]['inbound_internal_links'] = $counts[$i];
        }

        return $pages;
    }

    /**
     * @param array<string, mixed> $site
     * @param array<string, mixed> $page
     * @param array<string, list<string>> $titles
     * @param array<string, list<string>> $descs
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function pageIssues(array $site, array $page, array $titles, array $descs, array $pages): array
    {
        $issues = [];
        $url = (string) ($page['url'] ?? '');
        $status = (int) ($page['http_status'] ?? 0);
        $push = function (string $code, string $severity, string $module, string $evidence, string $action) use (&$issues, $url): void {
            $issues[] = [
                'code' => $code,
                'severity' => $severity,
                'module' => $module,
                'url' => $url,
                'evidence' => $evidence,
                'suggested_action_type' => $action,
            ];
        };

        if ($status === 404) {
            $push('STATUS_404', 'high', 'indexability', 'HTTP 404', 'fix_404');
        } elseif ($status === 410) {
            $push('STATUS_410', 'medium', 'indexability', 'HTTP 410', 'fix_404');
        } elseif ($status === 403) {
            $push('STATUS_403', 'high', 'indexability', 'HTTP 403', 'review_access');
        } elseif ($status >= 500 && $status <= 599) {
            $push('STATUS_5XX', 'critical', 'indexability', 'HTTP '.$status, 'fix_server_error');
        }

        $chain = array_values(array_map('strval', $page['redirect_chain'] ?? []));
        if (count($chain) !== count(array_unique($chain)) || ($page['redirect_loop'] ?? false)) {
            $push('REDIRECT_LOOP', 'critical', 'indexability', '重定向链包含重复 URL', 'fix_redirect');
        } elseif (max(0, count($chain) - 1) > (int) $this->thresholds['redirect_chain_max']) {
            $push('REDIRECT_CHAIN', 'medium', 'links', '重定向跳数 '.max(0, count($chain) - 1), 'fix_redirect');
        }

        $final = (string) ($page['final_url'] ?? $url);
        $preferHttps = (bool) ($site['prefer_https'] ?? true);
        $preferWww = (bool) ($site['prefer_www'] ?? false);
        if ($status === 200 && $preferHttps && str_starts_with(strtolower($final), 'http://')) {
            $push('HTTPS_MIXED', 'high', 'links', '最终 URL 仍是 HTTP，站点偏好 HTTPS', 'force_https');
        }
        $host = strtolower((string) (parse_url($final, PHP_URL_HOST) ?: ''));
        $isWww = str_starts_with($host, 'www.');
        if ($status === 200 && $host !== '' && $isWww !== $preferWww) {
            $push('WWW_INCONSISTENT', 'high', 'links', '主机名 www 与站点规范化设置不一致', 'normalize_host');
        }

        if (! empty($page['in_sitemap']) && $status >= 400) {
            $push('SITEMAP_INVALID_URL', 'medium', 'indexability', 'Sitemap 包含状态码 '.$status.' 的 URL', 'fix_sitemap');
        }
        if (! empty($page['robots_blocked']) && ! empty($page['important'])) {
            $push('ROBOTS_BLOCK_IMPORTANT', 'critical', 'indexability', 'robots.txt 阻止了重要 URL', 'review_robots');
        }

        if ($status !== 200) {
            return $issues;
        }

        $title = $this->normText($page['title'] ?? null);
        $desc = $this->normText($page['meta_description'] ?? null);
        $h1s = array_values(array_filter(array_map(fn ($h) => $this->normText($h), $page['h1'] ?? [])));
        $robots = strtolower((string) ($page['robots_meta'] ?? ''));
        $noindex = str_contains($robots, 'noindex');

        if ($title === '') {
            $push('TITLE_MISSING', 'critical', 'basic', 'title 为空', 'update_title');
        } else {
            $len = mb_strlen($title);
            if ($len < (int) $this->thresholds['title_min']) {
                $push('TITLE_TOO_SHORT', 'medium', 'basic', 'Title 长度 '.$len, 'update_title');
            }
            if ($len > (int) $this->thresholds['title_max']) {
                $push('TITLE_TOO_LONG', 'low', 'basic', 'Title 长度 '.$len, 'update_title');
            }
            if (count($titles[$title] ?? []) > 1) {
                $push('TITLE_DUPLICATE', 'high', 'basic', '相同 Title 还出现在：'.implode('，', array_diff($titles[$title], [$url])), 'update_title');
            }
        }

        if ($desc === '') {
            $push('DESC_MISSING', 'high', 'basic', 'meta description 为空', 'update_description');
        } else {
            $len = mb_strlen($desc);
            if ($len < (int) $this->thresholds['desc_min']) {
                $push('DESC_TOO_SHORT', 'low', 'basic', 'Description 长度 '.$len, 'update_description');
            }
            if ($len > (int) $this->thresholds['desc_max']) {
                $push('DESC_TOO_LONG', 'low', 'basic', 'Description 长度 '.$len, 'update_description');
            }
            if (count($descs[$desc] ?? []) > 1) {
                $push('DESC_DUPLICATE', 'medium', 'basic', '相同 Description 出现在多个 URL', 'update_description');
            }
        }

        if ($h1s === []) {
            $push('H1_MISSING', 'high', 'content', '没有 H1', 'update_h1');
        } elseif (count($h1s) > 1) {
            $push('H1_MULTIPLE', 'medium', 'content', 'H1 数量 '.count($h1s), 'update_h1');
        }
        if ($title !== '' && $h1s !== [] && ! $this->overlaps($title, $h1s[0])) {
            $push('H1_TITLE_MISMATCH', 'low', 'content', 'H1 与 Title 缺少共同词', 'update_h1');
        }
        if ($this->headingSkips($page['headings'] ?? [])) {
            $push('HEADING_HIERARCHY', 'low', 'content', '标题层级出现跳跃', 'fix_headings');
        }
        if ((int) ($page['word_count'] ?? 0) < (int) $this->thresholds['thin_words']) {
            $push('THIN_CONTENT', 'medium', 'content', '正文字数 '.(int) ($page['word_count'] ?? 0), 'expand_content');
        }

        $images = $page['images'] ?? [];
        $missingAlt = 0;
        foreach ($images as $image) {
            if (! is_array($image)) {
                continue;
            }
            $alt = $image['alt'] ?? null;
            if ($alt === null || trim((string) $alt) === '') {
                $missingAlt++;
            }
        }
        if ($missingAlt > 0) {
            $push('IMG_ALT_MISSING', 'low', 'content', $missingAlt.' 张图片缺少 alt', 'add_alt');
        }

        $query = (string) (parse_url($url, PHP_URL_QUERY) ?: '');
        if ($query !== '' && preg_match('/(^|&)(phpsessid|jsessionid|sid)=/i', $query)) {
            $push('URL_PARAMETERS_NOISY', 'medium', 'basic', 'URL 含会话参数', 'canonicalize_url');
        }

        if ($this->looksSoft404($title, $h1s)) {
            $push('SOFT_404', 'high', 'indexability', 'HTTP 200，但 Title/H1 像错误页', 'fix_soft_404');
        }

        if ($noindex && ! empty($page['important'])) {
            $push('NOINDEX_IMPORTANT', 'critical', 'indexability', '重要页面带 noindex', 'review_robots');
        }

        $canonical = trim((string) ($page['canonical'] ?? ''));
        if ($canonical === '') {
            $push('CANONICAL_MISSING', 'medium', 'indexability', '缺少 canonical', 'fix_canonical');
        } else {
            $canonicalHost = strtolower((string) (parse_url($canonical, PHP_URL_HOST) ?: ''));
            $siteHost = strtolower((string) ($site['host'] ?? ''));
            $bare = static fn (string $h): string => (string) preg_replace('/^www\./', '', $h);
            if ($canonicalHost !== '' && $siteHost !== '' && $bare($canonicalHost) !== $bare($siteHost)) {
                $push('CANONICAL_EXTERNAL', 'high', 'indexability', 'canonical 指向 '.$canonicalHost, 'fix_canonical');
            } else {
                $target = $this->findPage($pages, $canonical);
                if ($target !== null && (int) ($target['http_status'] ?? 200) >= 400) {
                    $push('CANONICAL_MISMATCH', 'high', 'indexability', 'canonical 指向非 200 页面', 'fix_canonical');
                }
            }
        }

        $important = ! empty($page['important']);
        $home = $this->isHome($url);
        if ($important && empty($page['in_sitemap']) && ! $noindex) {
            $push('SITEMAP_MISSING_URL', 'medium', 'indexability', '重要页面不在 Sitemap', 'fix_sitemap');
        }
        $inbound = (int) ($page['inbound_internal_links'] ?? 0);
        if (! $home && $inbound === 0 && ! $noindex) {
            $push('ORPHAN_PAGE', 'medium', 'links', '没有内部入链', 'add_internal_links');
        }
        if ($important && ! $home && $inbound > 0 && $inbound < (int) $this->thresholds['important_min_inlinks']) {
            $push('IMPORTANT_PAGE_LOW_INLINKS', 'medium', 'links', '重要页面入链 '.$inbound, 'add_internal_links');
        }
        if ((int) ($page['depth'] ?? 0) > (int) $this->thresholds['depth_max']) {
            $push('DEPTH_TOO_DEEP', 'low', 'links', '点击深度 '.(int) $page['depth'], 'add_internal_links');
        }

        foreach ($page['internal_links'] ?? [] as $link) {
            if (! is_array($link)) {
                continue;
            }
            $href = (string) ($link['href'] ?? '');
            $target = $this->findPage($pages, $href);
            $linkStatus = (int) ($link['status'] ?? ($target['http_status'] ?? 0));
            if ($linkStatus >= 400) {
                $push('BROKEN_INTERNAL_LINK', 'high', 'links', '失效内链 '.$href.'（'.$linkStatus.'）', 'fix_broken_link');
                break;
            }
        }

        $schemaRaw = trim((string) ($page['schema_json'] ?? ''));
        if ($schemaRaw !== '') {
            $decoded = json_decode($schemaRaw, true);
            if (! is_array($decoded)) {
                $push('SCHEMA_JSON_INVALID', 'medium', 'schema', 'JSON-LD 无法解析', 'review_schema');
            } else {
                $type = $decoded['@type'] ?? ($decoded[0]['@type'] ?? null);
                $node = isset($decoded['@type']) ? $decoded : ($decoded[0] ?? []);
                if ($type === 'Product' && empty($node['name'])) {
                    $push('SCHEMA_TYPE_MISMATCH', 'high', 'schema', 'Product 缺少 name。只提示，不自动补不符合正文的 Schema。', 'review_schema');
                }
            }
        }

        $langs = [];
        foreach ($page['hreflang'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lang = strtolower((string) ($row['lang'] ?? ''));
            $href = (string) ($row['href'] ?? '');
            if ($lang === '') {
                continue;
            }
            if (isset($langs[$lang]) && $langs[$lang] !== $href) {
                $push('HREFLANG_BASIC_CONFLICT', 'low', 'indexability', 'hreflang '.$lang.' 指向了不同 URL', 'review_hreflang');
                break;
            }
            $langs[$lang] = $href;
        }

        return $issues;
    }

    /** @param list<array<string, mixed>> $pages */
    private function findPage(array $pages, string $url): ?array
    {
        $needle = $this->normUrl($url);
        if ($needle === '') {
            return null;
        }
        foreach ($pages as $page) {
            if ($this->normUrl((string) ($page['url'] ?? '')) === $needle) {
                return $page;
            }
            if ($this->normUrl((string) ($page['final_url'] ?? '')) === $needle) {
                return $page;
            }
        }

        return null;
    }

    private function looksSoft404(string $title, array $h1s): bool
    {
        $blob = mb_strtolower($title.' '.implode(' ', $h1s));
        foreach (['页面不存在', '找不到页面', '页面未找到', '404 not found', 'page not found'] as $needle) {
            if (str_contains($blob, $needle)) {
                return true;
            }
        }

        return (bool) preg_match('/^(404|not found)\b/u', $blob);
    }

    /** @param list<array<string, mixed>> $headings */
    private function headingSkips(array $headings): bool
    {
        $seen = [1 => false, 2 => false, 3 => false];
        foreach ($headings as $heading) {
            if (! is_array($heading)) {
                continue;
            }
            $level = (int) ($heading['level'] ?? 0);
            if ($level === 3 && ! $seen[2]) {
                return true;
            }
            if ($level === 4 && ! $seen[3]) {
                return true;
            }
            if (isset($seen[$level])) {
                $seen[$level] = true;
            }
        }

        return false;
    }

    private function overlaps(string $title, string $h1): bool
    {
        $a = $this->tokens($title);
        $b = $this->tokens($h1);
        if ($a === [] || $b === []) {
            return true;
        }

        return array_intersect($a, $b) !== [];
    }

    /** @return list<string> */
    private function tokens(string $text): array
    {
        $text = mb_strtolower($text);
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $text) ?: [];
        $out = [];
        foreach ($parts as $part) {
            if (mb_strlen($part) >= 2) {
                $out[] = $part;
            }
        }

        return $out;
    }

    private function normText(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    private function normUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return rtrim(strtolower($url), '/');
        }
        $host = strtolower((string) $parts['host']);
        $path = $parts['path'] ?? '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $host.$path;
    }

    private function isHome(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);

        return $path === null || $path === '' || $path === '/';
    }
}
