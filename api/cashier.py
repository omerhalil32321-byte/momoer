from http.server import BaseHTTPRequestHandler
import json
import cloudscraper
from curl_cffi import requests as cffi_requests

class handler(BaseHTTPRequestHandler):
    def do_POST(self):
        try:
            length = int(self.headers.get('Content-Length', 0))
            raw_body = self.rfile.read(length).decode('utf-8') if length > 0 else '{}'
            body = json.loads(raw_body)
        except Exception as e:
            self._send_json({"ok": False, "error": f"خطأ في قراءة الطلب: {str(e)}"})
            return

        base_url = str(body.get('cashier_url') or 'https://agents.ichancy200.com').strip().rstrip('/')
        username = str(body.get('cashier_user') or '').strip()
        password = str(body.get('cashier_pass') or '').strip()
        endpoint = str(body.get('endpoint') or '').strip().lstrip('/')
        payload  = body.get('payload') if isinstance(body.get('payload'), dict) else {}
        proxy    = str(body.get('proxy_url') or '').strip()

        if not username or not password:
            self._send_json({"ok": False, "error": "اسم المستخدم أو كلمة سر الكاشيرة فارغة"})
            return

        login_url  = f"{base_url}/global/api/User/signIn"
        target_url = f"{base_url}/global/api/{endpoint}"
        login_data = {"username": username, "password": password}

        headers_base = {
            "Accept": "application/json, text/plain, */*",
            "Content-Type": "application/json",
            "Origin": base_url,
            "Referer": f"{base_url}/",
            "Accept-Language": "ar,en-US;q=0.9,en;q=0.8",
            "Cache-Control": "no-cache",
            "Pragma": "no-cache"
        }

        def run_with_proxy(proxy_str):
            proxies = {"http": proxy_str, "https": proxy_str} if proxy_str else None
            errors = []

            # 1) تجربة curl_cffi ببصمة Chrome 124
            for imp in ["chrome124", "chrome120", "safari17_0"]:
                try:
                    sess = cffi_requests.Session(impersonate=imp)
                    try:
                        sess.get(f"{base_url}/", headers=headers_base, proxies=proxies, timeout=12)
                    except Exception:
                        pass

                    r_login = sess.post(
                        login_url,
                        json=login_data,
                        headers=headers_base,
                        proxies=proxies,
                        timeout=18
                    )
                    if r_login.status_code == 200:
                        login_json = r_login.json() if r_login.text else {}
                        token = (
                            login_json.get("result", {}).get("token")
                            or login_json.get("token")
                            or ""
                        )
                        req_headers = dict(headers_base)
                        if token:
                            req_headers["Authorization"] = f"Bearer {token}"

                        r_req = sess.post(
                            target_url,
                            json=payload,
                            headers=req_headers,
                            proxies=proxies,
                            timeout=18
                        )
                        data = r_req.json() if r_req.text else {}
                        notif = data.get("notification") if isinstance(data, dict) else None
                        has_err = bool(notif and isinstance(notif, list) and notif[0].get("isError"))

                        if 200 <= r_req.status_code < 300 and not has_err:
                            return {"ok": True, "data": data, "method": f"curl_cffi:{imp}"}
                        else:
                            err_txt = (
                                (notif[0].get("content") if (notif and isinstance(notif, list)) else None)
                                or (data.get("message") if isinstance(data, dict) else None)
                                or f"HTTP {r_req.status_code}"
                            )
                            return {"ok": False, "error": str(err_txt)}
                    else:
                        errors.append(f"cffi({imp})->HTTP {r_login.status_code}")
                except Exception as ex:
                    errors.append(f"cffi({imp})->{str(ex)[:80]}")

            # 2) تجربة cloudscraper
            try:
                scraper = cloudscraper.create_scraper(
                    browser={"browser": "chrome", "platform": "windows", "desktop": True}
                )
                try:
                    scraper.get(f"{base_url}/", headers=headers_base, proxies=proxies, timeout=12)
                except Exception:
                    pass

                r_login = scraper.post(
                    login_url,
                    json=login_data,
                    headers=headers_base,
                    proxies=proxies,
                    timeout=18
                )
                if r_login.status_code == 200:
                    login_json = r_login.json() if r_login.text else {}
                    token = (
                        login_json.get("result", {}).get("token")
                        or login_json.get("token")
                        or ""
                    )
                    req_headers = dict(headers_base)
                    if token:
                        req_headers["Authorization"] = f"Bearer {token}"

                    r_req = scraper.post(
                        target_url,
                        json=payload,
                        headers=req_headers,
                        proxies=proxies,
                        timeout=18
                    )
                    data = r_req.json() if r_req.text else {}
                    notif = data.get("notification") if isinstance(data, dict) else None
                    has_err = bool(notif and isinstance(notif, list) and notif[0].get("isError"))

                    if 200 <= r_req.status_code < 300 and not has_err:
                        return {"ok": True, "data": data, "method": "cloudscraper"}
                    else:
                        err_txt = (
                            (notif[0].get("content") if (notif and isinstance(notif, list)) else None)
                            or (data.get("message") if isinstance(data, dict) else None)
                            or f"HTTP {r_req.status_code}"
                        )
                        return {"ok": False, "error": str(err_txt)}
                else:
                    errors.append(f"scraper->HTTP {r_login.status_code}")
            except Exception as ex2:
                errors.append(f"scraper->{str(ex2)[:80]}")

            return {"ok": False, "error": " | ".join(errors) if errors else "HTTP 403"}

        # أولاً: إذا يوجد بروكسي جرب به
        if proxy:
            res = run_with_proxy(proxy)
            if res.get("ok"):
                self._send_json(res)
                return
            proxy_err = res.get("error", "")
            # ثانياً: جرب بدون بروكسي كمحاولة احتياطية
            direct_res = run_with_proxy("")
            if direct_res.get("ok"):
                self._send_json(direct_res)
                return
            self._send_json({
                "ok": False,
                "error": f"فشل عبر البروكسي ({proxy_err}) والمباشر ({direct_res.get('error', '')})"
            })
            return

        # بدون بروكسي
        res = run_with_proxy("")
        if not res.get("ok") and "403" in str(res.get("error", "")):
            res["error"] = f"{res.get('error')} — أضف بروكسي سكني (Residential Proxy) في إعدادات الكاشيرة"
        self._send_json(res)

    def _send_json(self, obj):
        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.end_headers()
        self.wfile.write(json.dumps(obj, ensure_ascii=False).encode("utf-8"))
