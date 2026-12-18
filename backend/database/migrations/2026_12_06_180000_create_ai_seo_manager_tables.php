<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('system_role', 32)->default('user');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->index();
            $table->string('name');
            $table->string('url');
            $table->string('normalized_host')->index();
            $table->string('country', 8)->default('cn');
            $table->string('language', 16)->default('zh-CN');
            $table->string('search_engine', 32)->default('google');
            $table->string('cms_type', 32)->default('unknown');
            $table->string('site_type', 32)->nullable();
            $table->string('execution_mode', 16)->default('suggest');
            $table->boolean('level3_enabled')->default(false);
            $table->boolean('auto_publish_enabled')->default(false);
            $table->string('status', 32)->default('active');
            $table->string('ownership_method', 32)->nullable();
            $table->string('gsc_status', 32)->default('unbound');
            $table->unsignedBigInteger('gsc_property_id')->nullable();
            $table->boolean('prefer_https')->default(true);
            $table->boolean('prefer_www')->default(false);
            $table->boolean('is_fixture')->default(false);
            $table->boolean('gsc_demo')->default(false);
            $table->text('verification_note')->nullable();
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->unique();
            $table->unsignedInteger('crawl_max_pages')->default(200);
            $table->unsignedInteger('crawl_concurrency')->default(2);
            $table->unsignedInteger('crawl_depth')->default(3);
            $table->unsignedInteger('crawl_delay_ms')->default(200);
            $table->unsignedInteger('ai_monthly_budget_cents')->default(2000);
            $table->unsignedInteger('gsc_row_limit')->default(5000);
            $table->unsignedInteger('retention_days')->default(14);
            $table->unsignedInteger('content_concurrency')->default(2);
            $table->json('thresholds_json')->nullable();
            $table->string('notification_email')->nullable();
            $table->timestamps();
        });

        Schema::create('site_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->foreignId('user_id')->index();
            $table->string('role', 32);
            $table->timestamps();
            $table->unique(['site_id', 'user_id']);
        });

        Schema::create('site_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('method', 16);
            $table->string('token');
            $table->string('status', 16)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamps();
        });

        Schema::create('gsc_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index();
            $table->string('google_sub')->nullable();
            $table->string('email')->nullable();
            $table->string('status', 32)->default('active');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('gsc_oauth_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gsc_account_id')->nullable();
            $table->foreignId('site_id')->nullable()->index();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('scopes')->default('https://www.googleapis.com/auth/webmasters.readonly');
            $table->string('status', 32)->default('active');
            $table->boolean('is_demo')->default(false);
            $table->timestamp('last_refreshed_at')->nullable();
            $table->timestamp('destroyed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gsc_properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->foreignId('gsc_account_id')->nullable();
            $table->string('property_uri');
            $table->string('property_type', 32);
            $table->string('status', 32)->default('bound');
            $table->boolean('is_demo')->default(false);
            $table->timestamp('bound_at')->nullable();
            $table->timestamp('unbound_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gsc_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('status', 32);
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->boolean('is_truncated')->default(false);
            $table->string('truncated_reason')->nullable();
            $table->unsignedInteger('rows_fetched')->default(0);
            $table->unsignedInteger('rows_upserted')->default(0);
            $table->unsignedInteger('revisions_applied')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gsc_sync_cursors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('dimension', 64);
            $table->date('cursor_date')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'dimension']);
        });

        Schema::create('gsc_search_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->date('date')->index();
            $table->string('query', 500);
            $table->string('page', 1000);
            $table->string('country', 8)->default('chn');
            $table->string('device', 16)->default('DESKTOP');
            $table->string('search_type', 32)->default('web');
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('ctr', 10, 6)->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->char('dimension_hash', 64);
            $table->unsignedInteger('revision_count')->default(1);
            $table->boolean('is_demo')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'dimension_hash']);
            $table->index(['site_id', 'date']);
        });

        Schema::create('gsc_data_retention_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('status', 32)->default('scheduled');
            $table->timestamp('purge_after')->nullable();
            $table->unsignedInteger('rows_targeted')->default(0);
            $table->unsignedInteger('rows_deleted')->default(0);
            $table->text('audit_note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('crawl_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->uuid('contract_job_id')->unique();
            $table->string('type', 32);
            $table->string('status', 32)->default('queued');
            $table->unsignedInteger('max_pages')->default(50);
            $table->unsignedInteger('pages_fetched')->default(0);
            $table->unsignedInteger('pages_failed')->default(0);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->boolean('is_fixture')->default(false);
            $table->text('error')->nullable();
            $table->json('stats_json')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('crawl_sitemaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('url');
            $table->unsignedInteger('url_count')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('url', 1000);
            $table->char('url_hash', 64);
            $table->unsignedSmallInteger('http_status')->default(0);
            $table->string('final_url', 1000)->nullable();
            $table->json('redirect_chain')->nullable();
            $table->string('title')->nullable();
            $table->text('meta_description')->nullable();
            $table->json('h1')->nullable();
            $table->json('headings')->nullable();
            $table->string('canonical')->nullable();
            $table->string('robots_meta')->nullable();
            $table->string('language', 16)->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->char('content_hash', 64)->nullable();
            $table->json('images')->nullable();
            $table->json('internal_links')->nullable();
            $table->json('external_links')->nullable();
            $table->text('schema_raw')->nullable();
            $table->json('hreflang')->nullable();
            $table->boolean('in_sitemap')->default(false);
            $table->boolean('robots_blocked')->default(false);
            $table->unsignedSmallInteger('depth')->default(0);
            $table->unsignedInteger('inbound_links')->default(0);
            $table->boolean('is_important')->default(false);
            $table->string('indexability_status', 32)->nullable();
            $table->string('render_mode', 32)->default('http');
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->timestamp('last_crawled_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'url_hash']);
        });

        Schema::create('seo_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('status', 32)->default('completed');
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('module_scores')->nullable();
            $table->unsignedInteger('issue_count')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seo_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->foreignId('audit_id')->nullable();
            $table->foreignId('page_id')->nullable();
            $table->string('code', 64)->index();
            $table->string('severity', 16)->index();
            $table->string('module', 32)->nullable();
            $table->string('url', 1000);
            $table->text('evidence')->nullable();
            $table->string('suggested_action_type', 64)->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamps();
        });

        Schema::create('keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('keyword');
            $table->string('language', 16)->default('zh-CN');
            $table->string('country', 8)->default('cn');
            $table->string('intent', 32)->nullable();
            $table->unsignedInteger('search_volume')->nullable();
            $table->string('volume_status', 16)->default('unknown');
            $table->decimal('difficulty', 6, 2)->nullable();
            $table->decimal('cpc', 8, 2)->nullable();
            $table->string('data_source', 32)->default('gsc');
            $table->string('confidence', 16)->default('observed');
            $table->boolean('is_predicted')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'keyword']);
        });

        Schema::create('keyword_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('name');
            $table->string('intent', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('keyword_group_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('keyword_group_id')->index();
            $table->foreignId('keyword_id')->index();
        });

        Schema::create('keyword_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('code', 64);
            $table->string('keyword');
            $table->string('page', 1000)->nullable();
            $table->unsignedInteger('clicks')->nullable();
            $table->unsignedInteger('impressions')->nullable();
            $table->decimal('ctr', 10, 6)->nullable();
            $table->decimal('position', 8, 2)->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('priority', 16)->default('medium');
            $table->text('reason');
            $table->string('suggested_action', 64)->nullable();
            $table->string('data_source', 32)->default('gsc');
            $table->string('volume_status', 16)->default('unknown');
            $table->string('position_kind', 32)->default('gsc_average_position');
            $table->boolean('is_demo')->default(false);
            $table->char('fingerprint', 64);
            $table->timestamps();
            $table->unique(['site_id', 'fingerprint']);
        });

        Schema::create('keyword_page_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('keyword');
            $table->string('page_url', 1000);
            $table->string('relation', 32)->default('observed');
            $table->timestamps();
        });

        Schema::create('ranking_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('keyword');
            $table->string('country', 8)->default('cn');
            $table->string('device', 16)->default('DESKTOP');
            $table->string('source', 32)->default('gsc_head');
            $table->boolean('active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'keyword', 'country', 'device']);
        });

        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 32);
            $table->string('name');
            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->unsignedInteger('timeout_seconds')->default(60);
            $table->string('health', 16)->default('healthy');
            $table->timestamps();
        });

        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->index();
            $table->string('model_name');
            $table->string('display_name');
            $table->string('model_type', 32)->default('chat');
            $table->unsignedInteger('context_limit')->default(8000);
            $table->unsignedInteger('max_output_tokens')->default(2000);
            $table->boolean('supports_json')->default(false);
            $table->boolean('supports_tools')->default(false);
            $table->boolean('supports_vision')->default(false);
            $table->boolean('verified_capabilities')->default(false);
            $table->decimal('input_price_per_mtok', 10, 4)->default(0);
            $table->decimal('output_price_per_mtok', 10, 4)->default(0);
            $table->string('currency', 8)->default('USD');
            $table->boolean('enabled')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('ai_agents', function (Blueprint $table) {
            $table->id();
            $table->string('role')->unique();
            $table->string('label');
            $table->text('description')->nullable();
            $table->text('system_prompt');
            $table->string('prompt_version', 32)->default('1');
            $table->boolean('enabled')->default(true);
            $table->boolean('mvp')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('role', 64);
            $table->string('priority', 4)->default('P2');
            $table->string('status', 32)->default('queued');
            $table->uuid('trace_id')->nullable()->index();
            $table->json('input_json')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_traces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('site_id')->index();
            $table->string('trigger_type', 64);
            $table->string('trigger_ref')->nullable();
            $table->string('priority', 4)->default('P2');
            $table->string('agent_role', 64);
            $table->string('status', 32)->default('running');
            $table->string('error_code')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('ai_trace_steps', function (Blueprint $table) {
            $table->id();
            $table->uuid('trace_id')->index();
            $table->unsignedSmallInteger('seq');
            $table->string('step_type', 64);
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_usage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('site_id')->nullable()->index();
            $table->string('agent_role', 64)->nullable();
            $table->unsignedBigInteger('provider_id')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->uuid('trace_id')->nullable()->index();
            $table->string('request_id')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedInteger('estimated_cost_cents')->default(0);
            $table->string('currency', 8)->default('USD');
            $table->boolean('is_estimated')->default(true);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('status', 32);
            $table->string('error_code')->nullable();
            $table->string('prompt_version', 32)->nullable();
            $table->json('model_snapshot')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('ai_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('scope', 32);
            $table->unsignedInteger('limit_cents');
            $table->unsignedInteger('spent_cents')->default(0);
            $table->unsignedInteger('reserved_cents')->default(0);
            $table->string('currency', 8)->default('USD');
            $table->timestamps();
            $table->unique(['site_id', 'scope']);
        });

        Schema::create('ai_budget_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('scope', 32);
            $table->uuid('trace_id')->nullable();
            $table->string('reservation_id')->unique();
            $table->unsignedInteger('ceiling_cents');
            $table->unsignedInteger('actual_cents')->nullable();
            $table->string('status', 16);
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_provider_health', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->unique();
            $table->string('status', 16)->default('healthy');
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('opened_until')->nullable();
            $table->timestamps();
        });

        Schema::create('site_seo_strategies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('stage_label');
            $table->json('goals_json')->nullable();
            $table->text('summary')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('strategy_memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('memory_type', 64);
            $table->char('fingerprint', 64);
            $table->string('title');
            $table->json('payload')->nullable();
            $table->uuid('source_trace_id')->nullable();
            $table->unsignedBigInteger('source_task_id')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'memory_type', 'fingerprint']);
        });

        Schema::create('automation_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->foreignId('page_id')->nullable();
            $table->string('type', 64);
            $table->string('title');
            $table->string('risk_level', 16)->default('medium');
            $table->string('execution_mode_required', 16)->default('review');
            $table->string('status', 32)->default('suggested');
            $table->json('payload')->nullable();
            $table->uuid('trace_id')->nullable();
            $table->char('fingerprint', 64);
            $table->json('baseline_metrics')->nullable();
            $table->json('after_metrics')->nullable();
            $table->timestamp('observation_until')->nullable();
            $table->string('observation_status', 32)->nullable();
            $table->text('attribution_note')->nullable();
            $table->boolean('applied_to_origin')->default(false);
            $table->boolean('rollback_supported')->default(false);
            $table->foreignId('created_by')->nullable();
            $table->foreignId('approved_by')->nullable();
            $table->text('result_message')->nullable();
            $table->timestamps();
            $table->index(['site_id', 'fingerprint']);
        });

        Schema::create('automation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->index();
            $table->foreignId('user_id')->nullable();
            $table->string('decision', 16);
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('site_id')->nullable()->index();
            $table->string('action', 64);
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamps();
        });

        Schema::create('page_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id');
            $table->foreignId('page_id');
            $table->foreignId('task_id')->nullable();
            $table->timestamp('acquired_at');
            $table->timestamps();
            $table->unique(['site_id', 'page_id']);
        });

        Schema::create('site_job_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id');
            $table->string('job_type', 64);
            $table->string('job_id');
            $table->string('status', 16)->default('running');
            $table->timestamp('acquired_at');
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'job_type']);
        });

        Schema::create('content_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('h1')->nullable();
            $table->longText('body')->nullable();
            $table->string('primary_keyword')->nullable();
            $table->string('status', 32)->default('draft');
            $table->string('publication_status', 32)->default('not_published');
            $table->boolean('auto_publish')->default(false);
            $table->unsignedBigInteger('writer_model_id')->nullable();
            $table->uuid('writer_trace_id')->nullable();
            $table->timestamp('human_confirmed_at')->nullable();
            $table->foreignId('human_confirmed_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('content_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_id')->index();
            $table->foreignId('site_id')->index();
            $table->string('writer_role', 64)->default('content_writer');
            $table->string('reviewer_role', 64)->default('content_reviewer');
            $table->unsignedBigInteger('writer_model_id')->nullable();
            $table->unsignedBigInteger('reviewer_model_id')->nullable();
            $table->string('verdict', 16);
            $table->json('rule_findings')->nullable();
            $table->json('reviewer_findings')->nullable();
            $table->text('disclaimer');
            $table->boolean('self_review_accepted')->default(false);
            $table->uuid('trace_id')->nullable();
            $table->timestamps();
        });

        Schema::create('content_review_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->index();
            $table->string('code', 64);
            $table->string('source', 16);
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('site_id')->nullable();
            $table->string('level', 16)->default('info');
            $table->string('title');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        $this->seedRbac();
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('content_review_issues');
        Schema::dropIfExists('content_reviews');
        Schema::dropIfExists('content_drafts');
        Schema::dropIfExists('site_job_locks');
        Schema::dropIfExists('page_locks');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('automation_approvals');
        Schema::dropIfExists('automation_tasks');
        Schema::dropIfExists('strategy_memories');
        Schema::dropIfExists('site_seo_strategies');
        Schema::dropIfExists('ai_provider_health');
        Schema::dropIfExists('ai_budget_reservations');
        Schema::dropIfExists('ai_budgets');
        Schema::dropIfExists('ai_usage_records');
        Schema::dropIfExists('ai_trace_steps');
        Schema::dropIfExists('ai_traces');
        Schema::dropIfExists('ai_tasks');
        Schema::dropIfExists('ai_agents');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
        Schema::dropIfExists('ranking_keywords');
        Schema::dropIfExists('keyword_page_mappings');
        Schema::dropIfExists('keyword_opportunities');
        Schema::dropIfExists('keyword_group_items');
        Schema::dropIfExists('keyword_groups');
        Schema::dropIfExists('keywords');
        Schema::dropIfExists('seo_issues');
        Schema::dropIfExists('seo_audits');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('crawl_sitemaps');
        Schema::dropIfExists('crawl_jobs');
        Schema::dropIfExists('gsc_data_retention_jobs');
        Schema::dropIfExists('gsc_search_analytics');
        Schema::dropIfExists('gsc_sync_cursors');
        Schema::dropIfExists('gsc_sync_logs');
        Schema::dropIfExists('gsc_properties');
        Schema::dropIfExists('gsc_oauth_tokens');
        Schema::dropIfExists('gsc_accounts');
        Schema::dropIfExists('site_verifications');
        Schema::dropIfExists('site_members');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('system_role');
        });
    }

    private function seedRbac(): void
    {
        $permissions = [
            'sites.create' => '添加站点',
            'sites.update' => '修改站点',
            'sites.view' => '查看站点',
            'gsc.bind' => '绑定 GSC',
            'gsc.unbind' => '解绑 GSC',
            'crawl.start' => '发起抓取',
            'audit.run' => '运行规则检测',
            'tasks.suggest' => '生成建议',
            'tasks.approve' => '审批任务',
            'tasks.execute' => '执行已批准任务',
            'content.generate' => '生成草稿',
            'content.review' => '审核内容',
            'content.publish_confirm' => '人工确认发布',
            'ai.manage' => '管理 AI',
            'members.manage' => '管理成员',
            'strategy.edit' => '编辑 SEO 目标',
            'budget.manage' => '管理预算',
            'settings.manage' => '系统设置',
        ];
        $permIds = [];
        foreach ($permissions as $name => $label) {
            $permIds[$name] = DB::table('permissions')->insertGetId([
                'name' => $name,
                'label' => $label,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roles = [
            'super_admin' => ['系统管理员', array_keys($permissions)],
            'owner' => ['站点所有者', [
                'sites.create', 'sites.update', 'sites.view', 'gsc.bind', 'gsc.unbind', 'crawl.start', 'audit.run',
                'tasks.suggest', 'tasks.approve', 'tasks.execute', 'content.generate', 'content.review',
                'content.publish_confirm', 'members.manage', 'strategy.edit', 'budget.manage',
            ]],
            'site_admin' => ['网站管理员', [
                'sites.update', 'sites.view', 'gsc.bind', 'gsc.unbind', 'crawl.start', 'audit.run',
                'tasks.suggest', 'tasks.approve', 'tasks.execute', 'content.generate', 'content.review',
                'content.publish_confirm', 'members.manage', 'strategy.edit',
            ]],
            'member' => ['团队成员', ['sites.view', 'tasks.suggest', 'content.generate', 'content.review', 'audit.run']],
            'readonly' => ['只读成员', ['sites.view']],
        ];
        foreach ($roles as $name => [$label, $perms]) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => $name,
                'label' => $label,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($perms as $perm) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permIds[$perm],
                ]);
            }
        }
    }
};
