from __future__ import annotations

import json
import os
import subprocess
import sys
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import redis

from worker.envelope import sign, verify


def heartbeat(client: redis.Redis, key: str) -> None:
    while True:
        client.set(key, int(time.time()))
        time.sleep(5)


def health() -> None:
    class Handler(BaseHTTPRequestHandler):
        def do_GET(self):  # noqa: N802
            body = b'{"status":"ok"}'
            self.send_response(200)
            self.send_header("Content-Type", "application/json")
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, fmt, *args):
            return

    ThreadingHTTPServer(("0.0.0.0", 8091), Handler).serve_forever()


def main() -> None:
    prefix = os.environ.get("REDIS_PREFIX", "aiseo:")
    client = redis.Redis(
        host=os.environ.get("REDIS_HOST", "redis"),
        port=int(os.environ.get("REDIS_PORT", "6379")),
        db=int(os.environ.get("REDIS_SHARED_DB", "2")),
        decode_responses=True,
    )
    secret = os.environ["WORKER_HMAC_SECRET"]
    threading.Thread(target=health, daemon=True).start()
    threading.Thread(target=heartbeat, args=(client, prefix + "worker:heartbeat"), daemon=True).start()
    job_key = prefix + "py:jobs"
    result_key = prefix + "py:results"
    while True:
        item = client.brpop(job_key, timeout=2)
        if item is None:
            continue
        raw = item[1]
        try:
            job = json.loads(raw)
        except json.JSONDecodeError:
            continue
        if not verify(job, secret):
            continue
        proc = subprocess.run(
            [sys.executable, "-m", "worker.crawl_job"],
            input=raw,
            text=True,
            capture_output=True,
            timeout=180,
            check=False,
        )
        if proc.returncode == 0 and proc.stdout.strip():
            client.lpush(result_key, proc.stdout.strip())
        else:
            failed = sign({
                "contract_version": "1.0",
                "job_id": job.get("job_id"),
                "site_id": job.get("site_id"),
                "type": "crawl_batch_result",
                "status": "failed",
                "stats": {"fetched": 0, "failed": 1},
                "pages": [],
                "errors": [{"message": (proc.stderr or proc.stdout or "worker failed")[:500]}],
                "finished_at": "1970-01-01T00:00:00Z",
            }, secret)
            client.lpush(result_key, json.dumps(failed, ensure_ascii=False))


if __name__ == "__main__":
    main()
