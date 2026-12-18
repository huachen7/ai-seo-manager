<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Support\ApiException;

final class ResponseValidator
{
    /** @param list<string> $allowedHosts */
    public function validate(string $role, string $content, array $allowedHosts = []): array
    {
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new ApiException('schema_validation_failed', '模型输出不是 JSON 对象');
        }

        if ($role === 'content_reviewer') {
            $verdict = $decoded['verdict'] ?? null;
            if (! in_array($verdict, ['pass', 'revise', 'reject'], true)) {
                throw new ApiException('schema_validation_failed', '审核结论必须是 pass、revise 或 reject');
            }
            if (! empty($decoded['factual_guarantee'])) {
                throw new ApiException('schema_validation_failed', '审核输出不得声称内容属实');
            }
            $decoded['factual_guarantee'] = false;
            $decoded['disclaimer'] = '自动检查只标记引用、过时表述和明显矛盾，不保证内容属实。发布前必须人工确认。';

            return $decoded;
        }

        if ($role === 'content_writer') {
            foreach (['title', 'body'] as $field) {
                if (! isset($decoded[$field]) || ! is_string($decoded[$field]) || trim($decoded[$field]) === '') {
                    throw new ApiException('schema_validation_failed', '草稿缺少 '.$field);
                }
            }
            unset($decoded['verdict'], $decoded['self_score']);

            return $decoded;
        }

        if (! isset($decoded['summary']) || ! is_string($decoded['summary'])) {
            throw new ApiException('schema_validation_failed', '缺少 summary');
        }
        if (isset($decoded['actions']) && ! is_array($decoded['actions'])) {
            throw new ApiException('schema_validation_failed', 'actions 必须是数组');
        }
        $allowed = [
            'update_title', 'update_description', 'update_h1', 'add_alt', 'add_internal_links',
            'expand_content', 'fix_canonical', 'rescan', 'create_draft', 'fix_404', 'review_access',
            'fix_server_error', 'fix_redirect', 'force_https', 'normalize_host', 'fix_sitemap',
            'review_robots', 'fix_headings', 'canonicalize_url', 'fix_soft_404', 'fix_broken_link',
            'review_schema', 'review_hreflang',
        ];
        foreach ($decoded['actions'] ?? [] as $action) {
            if (! is_array($action)) {
                throw new ApiException('schema_validation_failed', '动作必须是对象');
            }
            $type = (string) ($action['type'] ?? '');
            if (! in_array($type, $allowed, true)) {
                throw new ApiException('schema_validation_failed', '不允许的动作类型 '.$type);
            }
            $target = (string) ($action['target_url'] ?? '');
            if ($target !== '' && $allowedHosts !== []) {
                $host = strtolower((string) (parse_url($target, PHP_URL_HOST) ?: ''));
                $bare = preg_replace('/^www\./', '', $host);
                $ok = false;
                foreach ($allowedHosts as $allowedHost) {
                    if (preg_replace('/^www\./', '', strtolower($allowedHost)) === $bare) {
                        $ok = true;
                    }
                }
                if (! $ok) {
                    throw new ApiException('schema_validation_failed', '动作 URL 不属于本站');
                }
            }
        }

        return $decoded;
    }
}
