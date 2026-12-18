"""Canonical JSON must match App\\Domain\\Crawl\\SignedEnvelope in Laravel."""

from __future__ import annotations

import hashlib
import hmac
import json
from typing import Any


def canonicalize(data: Any) -> str:
    if isinstance(data, dict):
        parts = []
        for key in sorted(data.keys(), key=lambda item: str(item)):
            parts.append(
                json.dumps(str(key), ensure_ascii=False, separators=(",", ":"))
                + ":"
                + canonicalize(data[key])
            )
        return "{" + ",".join(parts) + "}"
    if isinstance(data, list):
        return "[" + ",".join(canonicalize(item) for item in data) + "]"
    if isinstance(data, bool):
        return "true" if data else "false"
    if data is None:
        return "null"
    if isinstance(data, int) and not isinstance(data, bool):
        return str(data)
    if isinstance(data, float):
        return json.dumps(data, separators=(",", ":"))
    return json.dumps(str(data), ensure_ascii=False, separators=(",", ":"))


def sign(message: dict, secret: str) -> dict:
    body = {key: value for key, value in message.items() if key != "signature"}
    body["signature"] = hmac.new(secret.encode(), canonicalize(body).encode(), hashlib.sha256).hexdigest()
    return body


def verify(message: dict, secret: str) -> bool:
    given = str(message.get("signature") or "")
    body = {key: value for key, value in message.items() if key != "signature"}
    if not given or not secret:
        return False
    calc = hmac.new(secret.encode(), canonicalize(body).encode(), hashlib.sha256).hexdigest()
    return hmac.compare_digest(calc, given)
