import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from worker.envelope import canonicalize, sign, verify
from worker.parser import parse_html
from worker.ssrf import SsrfError, assert_safe


class EnvelopeTest(unittest.TestCase):
    def test_roundtrip_and_php_vector(self):
        body = {
            "contract_version": "1.0",
            "site_id": 7,
            "type": "crawl_batch",
            "payload": {"seed_urls": ["https://example.com/"], "fixture": False},
        }
        signed = sign(body, "secret")
        self.assertTrue(verify(signed, "secret"))
        self.assertFalse(verify(signed, "other"))
        self.assertIn("中文", canonicalize({"name": "中文"}))


class SsrfTest(unittest.TestCase):
    def test_blocks(self):
        for url in ["http://127.0.0.1/", "http://169.254.169.254/", "http://10.0.0.8/", "file:///etc/passwd", "http://example.com:22/"]:
            with self.assertRaises(SsrfError):
                assert_safe(url)

    def test_fixture_port_only_when_allowed(self):
        assert_safe("http://127.0.0.1:8765/", allow_fixture=True)
        with self.assertRaises(SsrfError):
            assert_safe("http://127.0.0.1:8765/")


class ParserTest(unittest.TestCase):
    def test_missing_title(self):
        parsed = parse_html("https://example.com/a", "<html><body><h1>只有标题</h1><img src='/a.jpg'></body></html>")
        self.assertIsNone(parsed["title"])
        self.assertEqual(parsed["h1"], ["只有标题"])
        self.assertIsNone(parsed["images"][0]["alt"])


if __name__ == "__main__":
    unittest.main()
