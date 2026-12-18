<?php

declare(strict_types=1);

namespace App\Domain\WordPress;

use App\Models\AutomationTask;
use App\Models\ContentDraft;
use App\Models\KeywordPageMapping;
use App\Models\Site;
use App\Models\SiteIntegration;
use App\Support\ApiException;
use Illuminate\Support\Facades\Http;

/**
 * 把审核/确认后的 SEO 动作真正写回 WordPress：
 * - 低风险动作改标题/摘要，并保存回滚数据
 * - 内容草稿发布为 WordPress 文章（可选内链、Article Schema、IndexNow）
 */
final class WordPressAutomation
{
    public const AUTO_APPLY_TYPES = ['update_title', 'update_description', 'update_meta', 'update_h1'];

    public function usable(Site $site): ?SiteIntegration
    {
        $integration = SiteIntegration::query()
            ->where('site_id', $site->id)
            ->where('enabled', true)
            ->first();

        return $integration !== null && $integration->isConfigured() ? $integration : null;
    }

    public function canAutoApply(Site $site, array $payload): bool
    {
        $integration = $this->usable($site);
        if ($integration === null || ! $integration->auto_apply_low_risk) {
            return false;
        }
        $type = (string) ($payload['type'] ?? '');
        if (! in_array($type, self::AUTO_APPLY_TYPES, true)) {
            return false;
        }
        if (($payload['target_url'] ?? '') === '') {
            return false;
        }

        return $this->value($payload, $type) !== null;
    }

    public function applyLowRisk(AutomationTask $task, Site $site): bool
    {
        $integration = $this->usable($site);
        if ($integration === null || ! $integration->auto_apply_low_risk) {
            return false;
        }
        $payload = $task->payload ?? [];
        $type = (string) ($payload['type'] ?? $task->type);
        if (! in_array($type, self::AUTO_APPLY_TYPES, true)) {
            return false;
        }
        $value = $this->value($payload, $type);
        $url = (string) ($payload['target_url'] ?? '');
        if ($value === null || $url === '') {
            return false;
        }

        $client = new WordPressClient($integration);
        $found = $client->findPostByUrl($url);
        if ($found === null) {
            throw new ApiException('wordpress_post_not_found', '在 WordPress 中找不到对应文章：'.$url, 422);
        }
        $postId = (int) ($found['id'] ?? 0);
        if ($postId <= 0) {
            throw new ApiException('wordpress_post_not_found', 'WordPress 未返回文章 ID', 422);
        }
        $post = $client->getPost($postId);
        $before = [
            'title' => (string) ($post['title']['raw'] ?? ''),
            'excerpt' => (string) ($post['excerpt']['raw'] ?? ''),
        ];
        $change = in_array($type, ['update_title', 'update_h1'], true)
            ? ['title' => $value]
            : ['excerpt' => $value];
        $client->updatePost($postId, $change);

        $task->forceFill([
            'payload' => array_merge($payload, [
                'wordpress' => [
                    'post_id' => $postId,
                    'before' => $before,
                    'after' => $change,
                    'applied_at' => now()->toIso8601String(),
                ],
            ]),
            'applied_to_origin' => true,
            'rollback_supported' => true,
        ])->save();

        return true;
    }

    public function rollback(AutomationTask $task, Site $site): AutomationTask
    {
        $integration = $this->usable($site);
        if ($integration === null) {
            throw new ApiException('wordpress_not_configured', '尚未配置并启用 WordPress 集成', 409);
        }
        $payload = $task->payload ?? [];
        $meta = $payload['wordpress'] ?? null;
        if (! is_array($meta) || empty($meta['post_id']) || ! is_array($meta['before'] ?? null)) {
            throw new ApiException('rollback_unavailable', '该任务没有可用的回滚数据', 409);
        }
        $restore = array_filter([
            'title' => $meta['before']['title'] ?? null,
            'excerpt' => $meta['before']['excerpt'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
        if ($restore === []) {
            throw new ApiException('rollback_unavailable', '原始内容为空，无法回滚', 409);
        }
        (new WordPressClient($integration))->updatePost((int) $meta['post_id'], $restore);

        $task->forceFill([
            'status' => 'rolled_back',
            'applied_to_origin' => false,
            'rollback_supported' => false,
            'result_message' => '已恢复 WordPress 原始标题/摘要。',
        ])->save();

        return $task->refresh();
    }

    /**
     * 发布（或更新已发布的）WordPress 文章。
     *
     * @return array<string, mixed>
     */
    public function publishDraft(ContentDraft $draft, Site $site): array
    {
        $integration = $this->usable($site);
        if ($integration === null) {
            throw new ApiException('wordpress_not_configured', '尚未配置并启用 WordPress 集成', 409);
        }
        $client = new WordPressClient($integration);
        $data = [
            'title' => (string) ($draft->title ?: $draft->h1 ?: '未命名文章'),
            'content' => $this->buildBody($draft, $site, $integration),
            'status' => 'publish',
        ];
        if (filled($draft->meta_description)) {
            $data['excerpt'] = (string) $draft->meta_description;
        }

        $post = $draft->external_post_id
            ? $client->updatePost((int) $draft->external_post_id, $data)
            : $client->createPost($data);

        $link = (string) ($post['link'] ?? '');
        $draft->forceFill([
            'external_post_id' => (int) ($post['id'] ?? 0) ?: null,
            'external_url' => $link !== '' ? $link : null,
            'external_status' => (string) ($post['status'] ?? 'publish'),
            'publication_status' => 'published',
        ])->save();

        $indexed = false;
        if ($integration->auto_submit_index && filled($integration->indexnow_key) && $link !== '') {
            try {
                $this->submitIndex($integration, $link);
                $indexed = true;
            } catch (\Throwable) {
                // 收录提交失败不应回滚已经成功发布的文章。
                $indexed = false;
            }
        }

        return [
            'external_post_id' => $draft->external_post_id,
            'external_url' => $draft->external_url,
            'external_status' => $draft->external_status,
            'index_submitted' => $indexed,
        ];
    }

    /** @return array<string, mixed> */
    public function submitIndex(SiteIntegration $integration, string $url): array
    {
        if (! filled($integration->indexnow_key)) {
            throw new ApiException('indexnow_not_configured', '未配置 IndexNow key', 409);
        }
        $host = (string) (parse_url((string) ($integration->base_url ?: $url), PHP_URL_HOST) ?: '');
        if ($host === '') {
            throw new ApiException('indexnow_not_configured', '无法确定站点域名', 409);
        }
        $response = Http::timeout(15)->post('https://api.indexnow.org/indexnow', [
            'host' => $host,
            'key' => (string) $integration->indexnow_key,
            'urlList' => [$url],
        ]);
        if (! $response->successful()) {
            throw new ApiException('indexnow_failed', 'IndexNow 提交失败（HTTP '.$response->status().'）', 422);
        }

        return ['submitted' => true, 'status' => $response->status(), 'url' => $url];
    }

    private function buildBody(ContentDraft $draft, Site $site, SiteIntegration $integration): string
    {
        $body = (string) ($draft->body ?? '');
        if ($body !== '' && ! str_contains($body, '<')) {
            $body = nl2br(e($body));
        }
        if ($integration->auto_internal_links) {
            $mappings = KeywordPageMapping::query()
                ->where('site_id', $site->id)
                ->where('page_url', '!=', (string) ($draft->external_url ?? ''))
                ->limit(30)
                ->get();
            foreach ($mappings as $mapping) {
                $keyword = trim((string) $mapping->keyword);
                $target = trim((string) $mapping->page_url);
                if ($keyword === '' || $target === '' || str_contains($body, 'href="'.e($target).'"')) {
                    continue;
                }
                $linked = $this->insertLink($body, $keyword, $target);
                if ($linked !== null) {
                    $body = $linked;
                }
            }
        }
        if ($integration->auto_schema) {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => (string) ($draft->title ?: $draft->h1 ?: ''),
                'description' => (string) ($draft->meta_description ?: ''),
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => (string) ($draft->external_url ?: $site->url),
                ],
            ];
            $json = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            $body .= "\n<script type=\"application/ld+json\">".$json.'</script>';
        }

        return $body;
    }

    private function insertLink(string $html, string $keyword, string $target): ?string
    {
        $parts = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }
        foreach ($parts as $index => $part) {
            if ($part === '' || str_starts_with($part, '<')) {
                continue;
            }
            $position = mb_strpos($part, $keyword);
            if ($position === false) {
                continue;
            }
            $parts[$index] = mb_substr($part, 0, $position)
                .'<a href="'.e($target).'">'.$keyword.'</a>'
                .mb_substr($part, $position + mb_strlen($keyword));

            return implode('', $parts);
        }

        return null;
    }

    private function value(array $payload, string $type): ?string
    {
        $candidate = $payload['new_value'] ?? $payload['value'] ?? null;
        if (in_array($type, ['update_title', 'update_h1'], true)) {
            $candidate ??= $payload['new_title'] ?? null;
        } else {
            $candidate ??= $payload['meta_description'] ?? $payload['new_description'] ?? null;
        }

        return is_string($candidate) && trim($candidate) !== '' ? trim($candidate) : null;
    }
}
