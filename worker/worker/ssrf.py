from __future__ import annotations

import ipaddress
import socket
from urllib.parse import urlparse


class SsrfError(Exception):
    pass


BLOCKED_HOSTS = {"localhost", "metadata.google.internal", "metadata.internal"}


def _public(ip: str) -> None:
    try:
        addr = ipaddress.ip_address(ip)
    except ValueError as exc:
        raise SsrfError("无效 IP") from exc
    if isinstance(addr, ipaddress.IPv6Address) and addr.ipv4_mapped is not None:
        _public(str(addr.ipv4_mapped))
        return
    if (
        addr.is_private
        or addr.is_loopback
        or addr.is_link_local
        or addr.is_reserved
        or addr.is_multicast
        or addr.is_unspecified
    ):
        raise SsrfError("拒绝私网、回环或元数据地址")


def assert_safe(url: str, *, allow_fixture: bool = False) -> None:
    parts = urlparse(url)
    if parts.scheme not in {"http", "https"} or not parts.hostname:
        raise SsrfError("只允许 http/https")
    if parts.username or parts.password:
        raise SsrfError("URL 含账号")
    port = parts.port or (443 if parts.scheme == "https" else 80)
    host = parts.hostname.lower()
    if allow_fixture and host == "127.0.0.1" and port == 8765:
        return
    if port not in {80, 443}:
        raise SsrfError("端口不允许")
    if host in BLOCKED_HOSTS or host.endswith(".local") or host.endswith(".internal"):
        raise SsrfError("内部主机")
    try:
        literal = ipaddress.ip_address(host)
        _public(str(literal))
        return
    except ValueError:
        pass
    try:
        infos = socket.getaddrinfo(host, port, type=socket.SOCK_STREAM)
    except socket.gaierror as exc:
        raise SsrfError("无法解析主机") from exc
    if not infos:
        raise SsrfError("无法解析主机")
    for info in infos:
        _public(info[4][0])
