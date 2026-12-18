# AI SEO Manager

多站点 SEO 管理台：GSC 数据、爬虫技术审计、关键词机会、任务审核、WordPress 自动写回与发布，以及竞品、外链、PageSpeed、GA4、SERP 查询。

官网：[Veylora](https://veylora.one/)

技术栈：Laravel 12（PHP 8.2+）、Vue 3 + Vite + Tailwind、Python Worker、MySQL 8、Redis 7。技术 SEO 由规则引擎判断，不依赖大模型。

## 功能

- **站点与 GSC**：多站点、Google Search Console OAuth、Property 绑定、每日同步、数据保留策略。
- **爬虫与审计**：Python Worker 抓取页面，规则引擎检查缺 Title/Description、404、重定向、canonical、Schema 等问题。
- **关键词机会**：只使用已观察到的 GSC 指标，搜索量未知时不编造；GSC 平均排名不代表实时 SERP。
- **任务中心**：建议、审核、执行、效果观察与策略记忆；高风险动作默认需要人工批准。
- **WordPress 自动化**：应用密码连接，自动改标题/摘要并支持回滚；发布草稿时自动内链、附加 Article Schema、提交 IndexNow。
- **增长模块**：竞品页面抓取对比、出站外链汇总、PageSpeed Insights 实时检测、GA4 数据、Google Custom Search SERP 查询。
- **AI（可选）**：不配置 AI 密钥也能正常使用以上功能；仅自动写文章与 AI 分析需要密钥。

## 本地启动

需要 PHP 8.2+、Composer、Node 20+、MySQL 8、Redis 7、Python 3.10+。

```bash
# 后端
cd backend
composer install
cp .env.example .env
php artisan key:generate
# 修改 .env 中的 DB_* 与 REDIS_*
php artisan migrate
php artisan db:seed --class=PreviewSeeder

# 前端（构建产物输出到 backend/public）
cd ../frontend
npm install
npm run build
```

启动：

```bash
cd backend
php artisan serve --host=localhost --port=8000
php artisan worker:drain-results
php artisan schedule:work
```

爬虫 Worker（另开终端）：

```bash
pip install -r worker/requirements.txt
cd worker
WORKER_HMAC_SECRET=preview-hmac-change-me REDIS_HOST=127.0.0.1 REDIS_SHARED_DB=2 python -m worker.main
```

管理台：<http://localhost:8000>

初始账号：`superadmin@preview.local` / `Preview123!`（首次登录后请立即修改）。

## WordPress 自动化

站点页进入「WordPress 自动化」，填写：

- 站点地址，例如 `https://example.com`
- WordPress 用户名
- 应用密码（WordPress 后台「用户 → 应用程序密码」生成，不是登录密码）
- 可选：IndexNow Key

保存后点「测试连接」。开启「自动应用低风险改标题/摘要」后，带新值的标题/摘要任务会直接写回并保存回滚数据；发布仍遵循人工确认或显式开启自动发布。

## 环境变量

`.env` 中常用项：

| 变量 | 说明 |
|---|---|
| `DB_*` / `REDIS_*` | 数据库与队列 |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | GSC 与 GA4 OAuth；回调默认 `http://localhost:8000/integrations/google/callback` |
| `GOOGLE_REDIRECT_URI` | 必须与 Google Cloud 中配置的回调完全一致 |
| `TRUSTED_PROXIES` | 只有放在 Nginx/Cloudflare 后面才需要 |
| `OPENAI_API_KEY` 等 | AI 可选，不配置不影响核心 SEO 功能 |

Google Cloud 需启用 Search Console API；使用 GA4 还需启用 Analytics Data API。

## 说明与限制

- 爬虫会表明身份并遵守 robots.txt。
- GSC 平均排名不是实时 SERP；GSC 未见不等于没有需求。
- 「外链」页面展示的是本站爬虫抓到的出站链接，不是第三方权威外链数据；真实外链数据需要 Ahrefs、Semrush 等数据源。
- GA4 与 SERP 查询需要各自的 Google 授权/API Key。
- 部署到公网前请更换数据库密码、`WORKER_HMAC_SECRET`，并配置 HTTPS。

## Docker

```bash
docker compose up --build -d
```

管理台默认映射到 <http://localhost:8080>，健康检查 `/api/health`。

## 测试

```bash
cd backend && php artisan test
cd worker && PYTHONPATH=. python -m unittest tests.test_worker
```
