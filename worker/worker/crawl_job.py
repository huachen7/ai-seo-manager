"""Run one signed crawl and print a signed result envelope."""

from __future__ import annotations

import json
import os
import sys
from datetime import datetime, timezone

from worker.envelope import sign, verify
from worker.parser import parse_html
from worker.ssrf import SsrfError, assert_safe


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


def main() -> None:
    job = json.loads(sys.stdin.read())
    secret = os.environ["WORKER_HMAC_SECRET"]
    if not verify(job, secret):
        print(json.dumps({"error": "bad signature"}))
        sys.exit(2)
    payload = job.get("payload") or {}
    stats = {"fetched": 0, "failed": 0, "scrapy_fetched": 0, "playwright": "not_installed"}
    sitemaps = []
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
