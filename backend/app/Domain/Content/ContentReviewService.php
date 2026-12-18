<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Models\AiModel;
use App\Models\ContentDraft;
use App\Models\ContentReview;
use App\Models\ContentReviewIssue;
use App\Models\KeywordPageMapping;
use App\Models\Page;
use App\Models\Site;
use App\Support\ApiException;

final class ContentReviewService
{
    public const DISCLAIMER = '自动检查只标记引用是否出现、过时年份和文内明显矛盾，不保证内容属实。发布前必须人工确认。系统默认不自动发布 AI 文章。';

    public function assertIndependent(string $writerRole, string $reviewerRole, ?int $writerModelId, ?int $reviewerModelId): void
    {
        if ($reviewerRole === $writerRole || $reviewerRole !== 'content_reviewer') {
            throw new ApiException('content_review_required', '不能用生成角色给自己当唯一审核');
        }
        if ($writerModelId !== null && $reviewerModelId !== null && $writerModelId === $reviewerModelId) {
            throw new ApiException('content_review_required', '审核模型必须与生成模型不同');
        }
    }

    /** @return list<array{code: string, message: string}> */
    public function ruleFindings(Site $site, ContentDraft $draft): array
    {
        $findings = [];
        $keyword = trim((string) $draft->primary_keyword);
        $title = (string) $draft->title;
        $h1 = (string) $draft->h1;
        $body = (string) $draft->body;
        if ($keyword !== '' && ! str_contains($title, $keyword) && ! str_contains($h1, $keyword)) {
            $findings[] = ['code' => 'keyword_coverage', 'message' => '主关键词未出现在 Title 或 H1'];
        }
        if ($keyword !== '') {
            $others = KeywordPageMapping::query()
                ->where('site_id', $site->id)
                ->where('keyword', $keyword)
                ->count();
            $pages = Page::query()->where('site_id', $site->id)->where('title', $title)->count();
            if ($others > 1) {
                $findings[] = ['code' => 'cannibalization', 'message' => '站内已有多个 URL 映射到同一主关键词'];
            }
            if ($title !== '' && $pages > 0) {
                $findings[] = ['code' => 'duplicate_title', 'message' => '草稿标题与已有页面标题重复'];
            }
        }
        $len = max(1, mb_strlen($body));
        if ($keyword !== '' && mb_substr_count($body, $keyword) / $len > 0.05) {
            $findings[] = ['code' => 'stuffing', 'message' => '主关键词在正文中的密度过高'];
        }
        if (preg_match('/最新/u', $body) && preg_match('/20(1[0-9]|2[0-4])/u', $body)) {
            $findings[] = ['code' => 'stale_claim', 'message' => '正文同时出现「最新」和较早年份，可能过时'];
        }
        if (! preg_match('/https?:\\/\\/|来源|参考文献/u', $body)) {
            $findings[] = ['code' => 'citation_missing', 'message' => '未看到引用或来源标记。这只说明引用缺失，不能据此判断事实真伪。'];
        }
        if (preg_match('/完全免费/u', $body) && preg_match('/起步价|售价/u', $body)) {
            $findings[] = ['code' => 'possible_contradiction', 'message' => '文内同时出现「完全免费」和价格表述，建议人工核对'];
        }

        return $findings;
    }

    public function store(Site $site, ContentDraft $draft, ?int $reviewerModelId, string $verdict, array $reviewerFindings, ?string $traceId): ContentReview
    {
        $writerModelId = $draft->writer_model_id ? (int) $draft->writer_model_id : null;
        if ($reviewerModelId === null) {
            $verdict = 'revise';
            $reviewerFindings[] = [
                'code' => 'independent_model_unavailable',
                'message' => '没有与生成模型不同的审核模型，因此不能通过。未使用生成模型给自己打分。',
            ];
        } else {
            $this->assertIndependent('content_writer', 'content_reviewer', $writerModelId, $reviewerModelId);
        }

        $rules = $this->ruleFindings($site, $draft);
        $blocking = array_filter($rules, fn ($row) => in_array($row['code'], ['keyword_coverage', 'cannibalization', 'duplicate_title', 'stuffing'], true));
        if ($blocking !== [] && $verdict === 'pass') {
            $verdict = 'revise';
        }

        $review = ContentReview::query()->create([
            'draft_id' => $draft->id,
            'site_id' => $site->id,
            'writer_role' => 'content_writer',
            'reviewer_role' => 'content_reviewer',
            'writer_model_id' => $writerModelId,
            'reviewer_model_id' => $reviewerModelId,
            'verdict' => $verdict,
            'rule_findings' => $rules,
            'reviewer_findings' => $reviewerFindings,
            'disclaimer' => self::DISCLAIMER,
            'self_review_accepted' => false,
            'trace_id' => $traceId,
        ]);
        foreach (array_merge($rules, $reviewerFindings) as $finding) {
            ContentReviewIssue::query()->create([
                'review_id' => $review->id,
                'code' => $finding['code'] ?? 'note',
                'source' => isset($finding['from_model']) ? 'reviewer' : 'rule',
                'message' => $finding['message'] ?? '',
            ]);
        }
        $draft->status = $verdict === 'pass' ? 'review_passed' : 'needs_revision';
        $draft->save();

        return $review;
    }

    public function pickReviewerModel(?int $writerModelId): ?AiModel
    {
        return AiModel::query()
            ->where('enabled', true)
            ->where('supports_json', true)
            ->where(function ($q) {
                $q->where('verified_capabilities', true)->orWhere('is_demo', true);
            })
            ->when($writerModelId, fn ($q) => $q->where('id', '!=', $writerModelId))
            ->orderBy('is_demo')
            ->first();
    }
}
