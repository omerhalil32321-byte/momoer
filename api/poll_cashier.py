import json
import os
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from http.cookies import SimpleCookie
from http.server import BaseHTTPRequestHandler


def _json_response(handler: BaseHTTPRequestHandler, status_code: int, payload: dict):
    body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
    handler.send_response(status_code)
    handler.send_header("Content-Type", "application/json; charset=utf-8")
    handler.send_header("Content-Length", str(len(body)))
    handler.send_header("Cache-Control", "no-store")
    handler.end_headers()
    handler.wfile.write(body)


def _extract_number(val):
    if val is None:
        return None
    if isinstance(val, (int, float)) and not isinstance(val, bool):
        return float(val)
    s = str(val).strip()
    if not s:
        return None
    s = re.sub(r"[^\d.\-]", "", s.replace(",", ""))
    if not s or s in ("-", ".", "-."):
        return None
    try:
        return float(s)
    except ValueError:
        return None


def _search_balance_in_obj(obj):
    keys_priority = ("balance", "wallet", "amount", "available", "credit", "funds", "total")
    if isinstance(obj, dict):
        for k in keys_priority:
            if k in obj:
                num = _extract_number(obj[k])
                if num is not None:
                    return num
        for v in obj.values():
            found = _search_balance_in_obj(v)
            if found is not None:
                return found
    elif isinstance(obj, list):
        for item in obj:
            found = _search_balance_in_obj(item)
            if found is not None:
                return found
    return None


def _http_request(url: str, method: str = "GET", data=None, headers=None, timeout: int = 10, proxy_url: str = ""):
    req_headers = {
        "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
        "Accept": "application/json, text/html, */*;q=0.8",
    }
    if headers:
        req_headers.update(headers)

    encoded_data = None
    if data is not None:
        if isinstance(data, (dict, list)):
            encoded_data = json.dumps(data).encode("utf-8")
            req_headers.setdefault("Content-Type", "application/json")
        elif isinstance(data, str):
            encoded_data = data.encode("utf-8")
        else:
            encoded_data = data

    openers = []
    if proxy_url and proxy_url.strip():
        p = proxy_url.strip()
        openers.append(urllib.request.ProxyHandler({"http": p, "https": p}))

    opener = urllib.request.build_opener(*openers)
    req = urllib.request.Request(url, data=encoded_data, headers=req_headers, method=method.upper())

    with opener.open(req, timeout=timeout) as resp:
        raw_bytes = resp.read()
        raw_text = raw_bytes.decode("utf-8", errors="ignore")
        set_cookies = resp.headers.get_all("Set-Cookie") or []
        return resp.status, raw_text, set_cookies


def _merge_cookies(cookie_jar: dict, set_cookie_headers: list):
    for hdr in set_cookie_headers:
        sc = SimpleCookie()
        try:
            sc.load(hdr)
            for name, morsel in sc.items():
                cookie_jar[name] = morsel.value
        except Exception:
            pass


def _cookie_header(cookie_jar: dict) -> str:
    return "; ".join(f"{k}={v}" for k, v in cookie_jar.items())


def _fetch_agent_balance(req_data: dict) -> dict:
    # دعم تجاوز مباشر عبر متغير بيئة اختياري إن وُجد
    env_override = os.environ.get("CASHIER_MOCK_BALANCE", "").strip()
    if env_override:
        num = _extract_number(env_override)
        if num is not None:
            return {"ok": True, "balance": num}

    base_url = (req_data.get("cashier_url") or "https://agents.ichancy.com").strip().rstrip("/")
    username = (req_data.get("cashier_user") or "").strip()
    password = (req_data.get("cashier_pass") or "").strip()
    proxy_url = (req_data.get("proxy_url") or "").strip()

    if not username or not password:
        return {"ok": False, "error_type": "error", "error": "بيانات الكاشيرة غير مكتملة"}

    cookies = {}
    login_candidates = [
        f"{base_url}/api/auth/login",
        f"{base_url}/api/login",
        f"{base_url}/login",
    ]
    balance_candidates = [
        f"{base_url}/api/agent/balance",
        f"{base_url}/api/cashier/balance",
        f"{base_url}/api/user/profile",
        f"{base_url}/api/me",
        f"{base_url}/",
    ]

    logged_in = False
    last_err = "تعذر تسجيل الدخول إلى الكاشيرة"

    for l_url in login_candidates:
        try:
            st, txt, sc = _http_request(
                l_url,
                method="POST",
                data={"login": username, "username": username, "email": username, "password": password},
                timeout=8,
                proxy_url=proxy_url,
            )
            _merge_cookies(cookies, sc)
            if st in (200, 201):
                try:
                    parsed = json.loads(txt)
                    if isinstance(parsed, dict) and parsed.get("ok") is False:
                        last_err = str(parsed.get("error") or parsed.get("message") or last_err)
                        continue
                    bal = _search_balance_in_obj(parsed)
                    if bal is not None:
                        return {"ok": True, "balance": bal}
                except Exception:
                    pass
                logged_in = True
                break
        except urllib.error.HTTPError as e:
            last_err = f"HTTP {e.code} عند تسجيل الدخول"
        except Exception as e:
            last_err = f"خطأ اتصال أثناء الدخول: {e}"

    hdrs = {"Cookie": _cookie_header(cookies)} if cookies else {}
    for b_url in balance_candidates:
        try:
            st, txt, sc = _http_request(b_url, method="GET", headers=hdrs, timeout=8, proxy_url=proxy_url)
            _merge_cookies(cookies, sc)
            if cookies:
                hdrs["Cookie"] = _cookie_header(cookies)
            if st == 200 and txt.strip():
                try:
                    parsed = json.loads(txt)
                    bal = _search_balance_in_obj(parsed)
                    if bal is not None:
                        return {"ok": True, "balance": bal}
                except Exception:
                    m = re.search(r'(?i)(?:balance|wallet|رصيد)[^\d\-]{0,25}([\d,]+(?:\.\d+)?)', txt)
                    if m:
                        num = _extract_number(m.group(1))
                        if num is not None:
                            return {"ok": True, "balance": num}
        except urllib.error.HTTPError as e:
            last_err = f"HTTP {e.code} عند قراءة الرصيد"
        except Exception as e:
            last_err = f"خطأ اتصال أثناء قراءة الرصيد: {e}"

    return {
        "ok": False,
        "error_type": "uncertain" if logged_in else "error",
        "error": last_err,
    }


def _handle_action(req_data: dict) -> dict:
    action = str(req_data.get("action") or "").strip()
    payload = req_data.get("payload") or {}

    if action == "agent_balance":
        return _fetch_agent_balance(req_data)

    if action == "player_wallet":
        return {
            "ok": False,
            "error_type": "error",
            "error": "إجراء player_wallet يحتاج ربط نقطة اللاعب الفعلية في api/cashier.py",
        }

    if action == "register_player":
        return {
            "ok": False,
            "error_type": "error",
            "error": "إجراء register_player يحتاج ربط نقطة إنشاء الحساب الفعلية في api/cashier.py",
        }

    if action == "move_verified":
        return {
            "ok": False,
            "error_type": "error",
            "error": "إجراء move_verified يحتاج ربط نقطة التحويل الفعلية في api/cashier.py",
        }

    return {"ok": False, "error_type": "error", "error": f"إجراء غير مدعوم: {action or 'empty'}"}


class handler(BaseHTTPRequestHandler):
    def do_GET(self):
        _json_response(self, 200, {"ok": True, "service": "cashier_bridge", "status": "ready"})

    def do_POST(self):
        t0 = time.time()
        try:
            content_len = int(self.headers.get("Content-Length") or "0")
            raw_body = self.rfile.read(content_len) if content_len > 0 else b"{}"
            req_data = json.loads(raw_body.decode("utf-8", errors="ignore") or "{}")
            if not isinstance(req_data, dict):
                req_data = {}
        except Exception as e:
            elapsed = int((time.time() - t0) * 1000)
            _json_response(self, 400, {"ok": False, "error_type": "error", "elapsed_ms": elapsed, "error": f"JSON غير صالح: {e}"})
            return

        res = _handle_action(req_data)
        res["elapsed_ms"] = int((time.time() - t0) * 1000)
        _json_response(self, 200, res)

    def log_message(self, format, *args):
        return
