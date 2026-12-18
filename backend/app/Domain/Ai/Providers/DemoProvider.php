<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

/** Scripted responses. They repeat numbers already present in the input and never invent volume or rank. */
final class DemoProvider implements AIProviderInterface
{
    public function chat(array $messages, array $options = []): array
    {
        $role = (string) ($options['agent_role'] ?? 'seo_analyst');
        $input = is_array($options['input'] ?? null) ? $options['input'] : [];
        $body = match ($role) {
            'keyword_researcher' => $this->keywords($input),
            'content_writer' => $this->writer($input),
            'content_reviewer' => $this->reviewer($input),
            default => $this->analyst($input),
        };

        return [
            'content' => json_encode($body, JSON_UNESCAPED_UNICODE),
            'usage' => ['input_tokens' => 90, 'output_tokens' => 70, 'cached_tokens' => 0],
            'model' => (string) ($options['model'] ?? 'demo-scripted'),
            'demo' => true,
        ];
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'demo' => true, 'message' => '演示模型可用，不会访问外部 AI 供应商'];
    }

    /** @param array<string, mixed> $input */
    private function analyst(array $input): array
    {
        $actions = [];
        foreach (array_slice($input['issues'] ?? [], 0, 3) as $issue) {
            if (! is_array($issue)) {
                continue;
            }
            $actions[] = [
                'type' => $issue['suggested_action_type'] ?? 'rescan',
                'target_url' => $issue['url'] ?? null,
                'issue_code' => $issue['code'] ?? null,
                'requires_approval' => true,
                'title' => '处理 '.$issue['code'].'：'.($issue['url'] ?? ''),
            ];
        }
        if ($actions === []) {
            foreach (array_slice($input['opportunities'] ?? [], 0, 2) as $opp) {
                if (! is_array($opp)) {
                    continue;
                }
                $actions[] = [
                    'type' => $opp['suggested_action'] ?? 'update_title',
                    'target_url' => $opp['page'] ?? null,
                    'issue_code' => $opp['code'] ?? null,
                    'requires_approval' => true,
                    'title' => ($opp['code'] ?? '机会').'：'.($opp['keyword'] ?? ''),
                ];
            }
        }

        return [
            'summary' => '【演示模型】只根据已提供的规则问题和 GSC 可见样本作说明。未编造搜索量。GSC 未见不等于没有需求。',
            'priority' => 'high',
            'issues' => [],
            'actions' => $actions,
        ];
    }

    /** @param array<string, mixed> $input */
    private function keywords(array $input): array
    {
        $groups = [];
        foreach ($input['queries'] ?? [] as $query) {
            if (! is_array($query)) {
                continue;
            }
            $groups[] = [
                'keyword' => $query['keyword'] ?? '',
                'intent' => $query['intent'] ?? 'informational',
                'page' => $query['page'] ?? null,
                'impressions' => $query['impressions'] ?? null,
                'clicks' => $query['clicks'] ?? null,
                'position' => $query['position'] ?? null,
                'search_volume' => null,
                'volume_status' => 'unknown',
                'predicted' => false,
                'note' => '来自当前 GSC 可见数据，不是完整词库。',
            ];
        }

        return [
            'summary' => '【演示模型】关键词说明只复述 GSC 已观察到的查询。扩展词若出现，也会标成预测且搜索量为未知。',
            'clusters' => $groups,
            'actions' => [],
        ];
    }

    /** @param array<string, mixed> $input */
    private function writer(array $input): array
    {
        $keyword = (string) ($input['keyword'] ?? '露营装备');

        return [
            'title' => $keyword.'选购笔记',
            'meta_description' => '围绕「'.$keyword.'」整理的草稿，发布前需要人工核对事实与引用。',
            'h1' => $keyword.'怎么选',
            'body' => '这是演示草稿，讨论 '.$keyword.' 的使用场景。文中没有伪造销量或排名。最新写法需要人工替换成可核对的来源。',
            'faq' => [],
            'schema_suggestion' => '如页面确实是文章，再考虑 Article。不要为了富媒体结果添加与正文不符的 Schema。',
        ];
    }

    /** @param array<string, mixed> $input */
    private function reviewer(array $input): array
    {
        $codes = [];
        foreach ($input['rule_findings'] ?? [] as $finding) {
            if (is_array($finding) && isset($finding['code'])) {
                $codes[] = (string) $finding['code'];
            }
        }
        $verdict = $codes === [] ? 'pass' : 'revise';

        return [
            'verdict' => $verdict,
            'reason_codes' => $codes === [] ? ['human_confirmation_required'] : $codes,
            'notes' => '【演示审核模型】独立于撰写模型。只提示引用、过时表述和明显矛盾，不保证内容属实。',
            'factual_guarantee' => false,
        ];
    }
}
