from http.server import BaseHTTPRequestHandler
import json
import time
import cloudscraper
from curl_cffi import requests as cffi_requests

SESSION_CACHE = {}


class handler(BaseHTTPRequestHandler):
    def do_POST(self):
        t0 = time.time()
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
        payload = body.get('payload') if isinstance(body.get('payload'), dict) else {}
        proxy = str(body.get('proxy_url') or '').strip()

        if not username or not password:
            self._send_json({"ok": False, "error": "اسم المستخدم أو كلمة سر الكاشيرة فارغة"})
            return

        login_url = f"{base_url}/global/api/User/signIn"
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

        cache_key = f"{base_url}|{username}|{proxy}"
        proxies = {"http": proxy, "https": proxy} if proxy else None

        def extract_token(resp_obj):
            if not resp_obj or not resp_obj.text:
                return ""
            try:
                j = resp_obj.json()
                if isinstance(j, dict):
                    return str(
                        (j.get("result") or {}).get("token")
                        or j.get("token")
                        or ""
                    ).strip()
            except Exception:
                pass
            return ""

        def is_response_error(status_code, data):
            if status_code < 200 or status_code >= 300:
                return True
            if isinstance(data, dict):
                if data.get("isError") is True or data.get("success") is False:
                    return True
                notif = data.get("notification")
                if isinstance(notif, list) and len(notif) > 0 and isinstance(notif[0], dict):
                    if notif[0].get("isError") is True:
                        return True
            return False

        def extract_error_text(status_code, data, fallback=""):
            if isinstance(data, dict):
                notif = data.get("notification")
                if isinstance(notif, list) and len(notif) > 0 and isinstance(notif[0], dict):
                    if notif[0].get("content"):
                        return str(notif[0]["content"])
                if data.get("message"):
                    return str(data["message"])
                if data.get("error"):
                    return str(data["error"])
            return fallback or f"HTTP {status_code}"

        def build_cffi_session(imp="chrome124"):
            sess = cffi_requests.Session(impersonate=imp)
            try:
                sess.get(f"{base_url}/", headers=headers_base, proxies=proxies, timeout=10)
            except Exception:
                pass
            r_login = sess.post(login_url, json=login_data, headers=headers_base, proxies=proxies, timeout=14)
            if r_login.status_code != 200:
                return None, "", f"فشل تسجيل الدخول (HTTP {r_login.status_code})"
            tok = extract_token(r_login)
            return sess, tok, ""

        def do_cffi_call(sess, tok, ep_name, pl_dict, retry_relogin=True):
            req_url = f"{base_url}/global/api/{ep_name.lstrip('/')}"
            req_headers = dict(headers_base)
            if tok:
                req_headers["Authorization"] = f"Bearer {tok}"

            try:
                r_req = sess.post(req_url, json=pl_dict, headers=req_headers, proxies=proxies, timeout=14)
                if r_req.status_code in (401, 403) and retry_relogin:
                    new_sess, new_tok, l_err = build_cffi_session("chrome124")
                    if new_sess:
                        SESSION_CACHE[cache_key] = {"sess": new_sess, "token": new_tok}
                        return do_cffi_call(new_sess, new_tok, ep_name, pl_dict, retry_relogin=False)
                try:
                    data = r_req.json() if r_req.text else {}
                except Exception:
                    data = {}
                if is_response_error(r_req.status_code, data):
                    return {
                        "ok": False,
                        "network_lost": False,
                        "error": extract_error_text(r_req.status_code, data),
                        "status_code": r_req.status_code
                    }
                return {"ok": True, "network_lost": False, "data": data, "status_code": r_req.status_code}
            except Exception as ex:
                return {"ok": False, "network_lost": True, "error": str(ex)[:120]}

        # استخدام الجلسة المفتوحة أو إنشاء واحدة جديدة
        cached = SESSION_CACHE.get(cache_key)
        sess = cached.get("sess") if isinstance(cached, dict) else None
        tok = cached.get("token", "") if isinstance(cached, dict) else ""

        if sess is None:
            sess, tok, login_err = build_cffi_session("chrome124")
            if sess is None:
                # تجربة cloudscraper كبديل في حال تعذر curl_cffi
                try:
                    scraper = cloudscraper.create_scraper(
                        browser={"browser": "chrome", "platform": "windows", "desktop": True}
                    )
                    try:
                        scraper.get(f"{base_url}/", headers=headers_base, proxies=proxies, timeout=10)
                    except Exception:
                        pass
                    r_l = scraper.post(login_url, json=login_data, headers=headers_base, proxies=proxies, timeout=14)
                    if r_l.status_code == 200:
                        t_sc = extract_token(r_l)
                        h_sc = dict(headers_base)
                        if t_sc:
                            h_sc["Authorization"] = f"Bearer {t_sc}"
                        r_q = scraper.post(target_url, json=payload, headers=h_sc, proxies=proxies, timeout=14)
                        d_q = r_q.json() if r_q.text else {}
                        if not is_response_error(r_q.status_code, d_q):
                            elapsed_ms = int((time.time() - t0) * 1000)
                            self._send_json({
                                "ok": True,
                                "data": d_q,
                                "method": "cloudscraper",
                                "elapsed_ms": elapsed_ms
                            })
                            return
                        self._send_json({
                            "ok": False,
                            "network_lost": False,
                            "error": extract_error_text(r_q.status_code, d_q),
                            "elapsed_ms": int((time.time() - t0) * 1000)
                        })
                        return
                except Exception:
                    pass

                self._send_json({
                    "ok": False,
                    "network_lost": False,
                    "error": login_err or "تعذر فتح جلسة مع الكاشيرة",
                    "elapsed_ms": int((time.time() - t0) * 1000)
                })
                return
            SESSION_CACHE[cache_key] = {"sess": sess, "token": tok}

        call_res = do_cffi_call(sess, tok, endpoint, payload, retry_relogin=True)
        elapsed_ms = int((time.time() - t0) * 1000)
        call_res["method"] = "curl_cffi:chrome124"
        call_res["elapsed_ms"] = elapsed_ms

        # في حال انقطع الاتصال أثناء عملية شحن/سحب، نقرأ رصيد اللاعب 3 مرات (1.5ث، 3ث، 5ث) دون إعادة إرسال العملية
        if not call_res.get("ok") and call_res.get("network_lost") and endpoint in ("Player/depositToPlayer", "Player/withdrawFromPlayer"):
            player_id = payload.get("playerId")
            poll_balances = []
            for delay_sec in (1.5, 3.0, 5.0):
                time.sleep(delay_sec)
                chk = do_cffi_call(sess, tok, "Player/getPlayerBalanceById", {"playerId": player_id}, retry_relogin=True)
                if chk.get("ok") and isinstance(chk.get("data"), dict):
                    d_chk = chk["data"]
                    bal_val = (
                        (d_chk.get("result") or {}).get("balance")
                        if isinstance(d_chk.get("result"), dict)
                        else d_chk.get("balance")
                    )
                    try:
                        if bal_val is not None:
                            poll_balances.append(float(bal_val))
                    except Exception:
                        pass
            call_res["poll_balances"] = poll_balances

        self._send_json(call_res)

    def _send_json(self, obj):
        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.end_headers()
        self.wfile.write(json.dumps(obj, ensure_ascii=False).encode("utf-8"))
