"""Run one signed crawl and print a signed result envelope."""

from __future__ import annotations

import json
import os
import sys
import threading
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlparse

from worker.envelope import sign, verify
from worker.parser import parse_html
from worker.ssrf import SsrfError, assert_safe


def fixture_path() -> Path:
    return Path(os.environ.get("FIXTURE_DIR", "/fixtures/demo-site"))


def load_fixture() -> dict:
    return json.loads((fixture_path() / "pages.json").read_text(encoding="utf-8"))


def serve_fixture(doc: dict) -> ThreadingHTTPServer:
    pages = {urlparse(page["url"]).path or "/": page for page in doc["pages"]}

    class Handler(BaseHTTPRequestHandler):
        def do_GET(self):  # noqa: N802
            path = urlparse(self.path).path or "/"
            if path == "/robots.txt":
                body = doc.get("robots", "").encode()
                self.send_response(200)
                self.send_header("Content-Type", "text/plain")
                self.end_headers()
                self.wfile.write(body)
                return
            page = pages.get(path)
            if page is None:
                self.send_response(404)
                self.end_headers()
                return
            status = int(page.get("http_status") or 200)
            if status in {301, 302, 303, 307, 308}:
                chain = page.get("redirect_chain") or []
                target = chain[1] if len(chain) > 1 else page.get("final_url") or "/"
                self.send_response(status)
                self.send_header("Location", target)
                self.end_headers()
                return
            body = (page.get("html") or "").encode()
            self.send_response(status)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, fmt, *args):
            return

    server = ThreadingHTTPServer(("127.0.0.1", 8765), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    return server


def merge_fixture(doc: dict) -> list[dict]:
    pages = []
    for raw in doc["pages"]:
        parsed = parse_html(raw["url"], raw.get("html") or "", int(raw.get("http_status") or 0))
        parsed.update({
            "http_status": raw.get("http_status"),
            "final_url": raw.get("final_url") or raw["url"],
            "redirect_chain": raw.get("redirect_chain") or [],
            "in_sitemap": raw.get("in_sitemap", False),
            "robots_blocked": raw.get("robots_blocked", False),
            "depth": raw.get("depth", 0),
            "important": raw.get("important", False),
            "internal_links": raw.get("internal_links") or [],
            "external_links": raw.get("external_links") or [],
            "hreflang": raw.get("hreflang") or [],
            "word_count": raw.get("word_count") if raw.get("word_count") is not None else parsed["word_count"],
            "title": raw["title"] if "title" in raw else parsed["title"],
            "render_mode": "http",
        })
        if raw.get("needs_render"):
            parsed["render_mode"] = "playwright_unavailable"
            parsed["render_note"] = "Playwright 浏览器未安装，已跳过渲染，没有假装抓到了渲染结果。"
        pages.append(parsed)
    return pages


def crawl_public(payload: dict) -> list[dict]:
    import httpx

    pages = []
    seeds = payload.get("seed_urls") or []
    max_pages = int(payload.get("max_pages") or 20)
    seen = set()
    queue = list(seeds)
    while queue and len(pages) < max_pages:
        url = queue.pop(0)
        if url in seen:
            continue
        seen.add(url)
        try:
            assert_safe(url)
        except SsrfError as exc:
            pages.append({"url": url, "http_status": 0, "error": str(exc), "render_mode": "blocked"})
            continue
        try:
            with httpx.Client(follow_redirects=False, timeout=15) as client:
                response = client.get(url, headers={"User-Agent": "AISEOManagerBot/1.0 (+https://localhost/bot)"})
        except Exception as exc:  # noqa: BLE001
            pages.append({"url": url, "http_status": 0, "error": str(exc), "render_mode": "http"})
            continue
        if response.is_redirect:
            nxt = response.headers.get("location")
            if nxt:
                try:
                    assert_safe(nxt)
                except SsrfError as exc:
                    pages.append({"url": url, "http_status": response.status_code, "error": str(exc), "render_mode": "blocked"})
                    continue
        parsed = parse_html(str(response.url), response.text, response.status_code)
        parsed["final_url"] = str(response.url)
        pages.append(parsed)
    return pages


def maybe_scrapy(urls: list[str]) -> int:
    try:
        from scrapy.crawler import CrawlerProcess

        from worker.spiders.site_spider import SiteSpider
    except Exception:
        return 0
    bucket: list[dict] = []
    process = CrawlerProcess(settings={"LOG_ENABLED": False, "TELNETCONSOLE_ENABLED": False})
    process.crawl(SiteSpider, start_urls=urls[:3], allow_fixture=True, max_pages=3, bucket=bucket)
    process.start(stop_after_crawl=True)
    return len(bucket)


def main() -> None:
    job = json.loads(sys.stdin.read())
    secret = os.environ["WORKER_HMAC_SECRET"]
    if not verify(job, secret):
        print(json.dumps({"error": "bad signature"}))
        sys.exit(2)
    payload = job.get("payload") or {}
    fixture = bool(payload.get("fixture"))
    stats = {"fetched": 0, "failed": 0, "scrapy_fetched": 0, "playwright": "not_installed"}
    sitemaps = []
    if fixture:
        doc = load_fixture()
        server = serve_fixture(doc)
        try:
            home = "http://127.0.0.1:8765/"
            stats["scrapy_fetched"] = maybe_scrapy([home, "http://127.0.0.1:8765/robots.txt"])
        except Exception as exc:  # noqa: BLE001
            stats["scrapy_error"] = str(exc)
        finally:
            server.shutdown()
        pages = merge_fixture(doc)
        sitemaps = [f"https://{doc['host']}/sitemap.xml"]
    else:
        pages = crawl_public(payload)
    stats["fetched"] = len(pages)
    try:
        import playwright  # noqa: F401
        stats["playwright"] = "package_present_browser_on_demand"
    except Exception:
        stats["playwright"] = "package_missing"
    result = sign({
        "contract_version": "1.0",
        "job_id": job["job_id"],
        "site_id": job["site_id"],
        "type": "crawl_batch_result",
        "status": "partial_success" if stats.get("scrapy_error") else "succeeded",
        "stats": stats,
        "pages": pages,
        "sitemaps": sitemaps,
        "errors": [],
        "finished_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    }, secret)
    sys.stdout.write(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    main()
