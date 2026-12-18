from __future__ import annotations

import scrapy

from worker.parser import parse_html


class SiteSpider(scrapy.Spider):
    name = "site"
    custom_settings = {
        "ROBOTSTXT_OBEY": True,
        "CONCURRENT_REQUESTS_PER_DOMAIN": 2,
        "DOWNLOAD_DELAY": 0,
        "LOG_ENABLED": False,
        "TELNETCONSOLE_ENABLED": False,
        "DOWNLOADER_MIDDLEWARES": {
            "worker.ssrf_middleware.SsrfMiddleware": 543,
        },
    }

    def __init__(self, start_urls=None, allow_fixture=False, max_pages=20, bucket=None, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self.start_urls = start_urls or []
        self.allow_fixture = allow_fixture
        self.max_pages = max_pages
        self.bucket = bucket if bucket is not None else []

    def start_requests(self):
        for url in self.start_urls[: self.max_pages]:
            yield scrapy.Request(url, callback=self.parse, meta={"allow_fixture": self.allow_fixture}, dont_filter=True)

    def parse(self, response):
        if len(self.bucket) >= self.max_pages:
            return
        parsed = parse_html(response.url, response.text, response.status)
        parsed["response_time_ms"] = int(response.meta.get("download_latency", 0) * 1000)
        self.bucket.append(parsed)
