"""Stand-in for Discovery's /api/search-console-verification (BLUE-2815) in the WordPress proof.

Answers the plugin as the server contract says, in the mode set through /__mode/<name>, and keeps
a log of every request the plugin made (/__log, /__log/clear). Also answers the plugin's other two
calls (ingest POST, Ads config) so they stay quiet. Test-only; never shipped (tests/ is excluded
from the release zip).

Run: python3 mock_server.py  (listens on 0.0.0.0:8080)
"""

import json
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlsplit

API_KEY = "bak_test_2815"
CODE_A = "BluerailsTestCodeA_0123456789abcdefXYZ"
CODE_B = "BluerailsTestCodeB-9876543210zyxwvuABC"

MODES = {
    "on-a": (200, {"enabled": True, "code": CODE_A}),
    "on-b": (200, {"enabled": True, "code": CODE_B}),
    "off": (200, {"enabled": False}),
    "xss": (200, {"enabled": True, "code": '"><script>alert(1)</script>'}),
    "short": (200, {"enabled": True, "code": "tooShort123"}),
    "notjson": (200, "<html>upstream error page</html>"),
    "truncated": (200, '{"enabled": true, "code": "BluerailsTes'),
    "500": (500, {"error": "internal"}),
    "403": (403, "<html><body>Request blocked by the firewall</body></html>"),
    "404": (404, "<html><body>Not Found</body></html>"),
    "401": (401, {"error": "invalid_api_key"}),
}

state = {"mode": "off", "log": []}


class Handler(BaseHTTPRequestHandler):
    def _send(self, status, body):
        raw = body.encode() if isinstance(body, str) else json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def do_GET(self):
        parts = urlsplit(self.path)
        if parts.path.startswith("/__mode/"):
            mode = parts.path[len("/__mode/"):]
            if mode not in MODES:
                return self._send(400, {"error": "unknown mode", "modes": sorted(MODES)})
            state["mode"] = mode
            return self._send(200, {"mode": mode})
        if parts.path == "/__log":
            return self._send(200, state["log"])
        if parts.path == "/__log/clear":
            state["log"] = []
            return self._send(200, {"cleared": True})
        if parts.path == "/api/ads-measurement-config":
            return self._send(200, {"enabled": False})
        if parts.path == "/api/search-console-verification":
            auth = self.headers.get("Authorization", "")
            if auth != "Bearer " + API_KEY:
                status, body = 401, {"error": "invalid_api_key"}
            else:
                status, body = MODES[state["mode"]]
            state["log"].append(
                {
                    "at": time.strftime("%H:%M:%S"),
                    "path": parts.path,
                    "site": parse_qs(parts.query).get("site", [None])[0],
                    "authorization_ok": auth == "Bearer " + API_KEY,
                    "accept": self.headers.get("Accept"),
                    "plugin_version": self.headers.get("X-Bluerails-Plugin-Version"),
                    "user_agent": self.headers.get("User-Agent"),
                    "mode": state["mode"],
                    "status": status,
                }
            )
            return self._send(status, body)
        return self._send(404, {"error": "not_found"})

    def do_POST(self):
        length = int(self.headers.get("Content-Length") or 0)
        self.rfile.read(length)
        return self._send(202, {})

    def log_message(self, *args):
        pass


if __name__ == "__main__":
    ThreadingHTTPServer(("0.0.0.0", 8080), Handler).serve_forever()
