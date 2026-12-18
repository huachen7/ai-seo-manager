from worker.ssrf import SsrfError, assert_safe


class SsrfMiddleware:
    def process_request(self, request, spider):
        try:
            assert_safe(request.url, allow_fixture=bool(request.meta.get("allow_fixture")))
        except SsrfError as exc:
            from scrapy.exceptions import IgnoreRequest

            spider.logger.warning("ssrf blocked %s", exc)
            raise IgnoreRequest(str(exc)) from exc
        return None
