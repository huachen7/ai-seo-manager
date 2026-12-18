from __future__ import annotations

import hashlib
import re

from bs4 import BeautifulSoup


def word_count(text: str) -> int:
    cjk = re.findall(r"[\u4e00-\u9fff]", text)
    latin = re.findall(r"[A-Za-z0-9]+", text)
    return len(cjk) + len(latin)


def parse_html(url: str, html: str, status: int = 200) -> dict:
    soup = BeautifulSoup(html or "", "lxml")
    title = soup.title.get_text(strip=True) if soup.title else None
    desc_tag = soup.find("meta", attrs={"name": re.compile("^description$", re.I)})
    description = desc_tag.get("content", "").strip() if desc_tag else None
    h1 = [node.get_text(strip=True) for node in soup.find_all("h1")]
    headings = [{"level": int(node.name[1]), "text": node.get_text(strip=True)} for node in soup.find_all(re.compile(r"^h[1-6]$"))]
    canonical_tag = soup.find("link", rel=lambda value: value and "canonical" in value)
    canonical = canonical_tag.get("href") if canonical_tag else None
    robots_tag = soup.find("meta", attrs={"name": re.compile("^robots$", re.I)})
    robots = robots_tag.get("content") if robots_tag else None
    images = []
    for image in soup.find_all("img"):
        images.append({"src": image.get("src") or "", "alt": image.get("alt")})
    text = soup.get_text(" ", strip=True)
    schema = None
    schema_tag = soup.find("script", attrs={"type": "application/ld+json"})
    if schema_tag and schema_tag.string:
        schema = schema_tag.string.strip()
    return {
        "url": url,
        "http_status": status,
        "title": title or None,
        "meta_description": description or None,
        "h1": h1,
        "headings": headings,
        "canonical": canonical,
        "robots_meta": robots,
        "word_count": word_count(text),
        "content_hash": hashlib.sha256(text.encode()).hexdigest(),
        "images": images,
        "schema_json": schema,
        "render_mode": "http",
    }
