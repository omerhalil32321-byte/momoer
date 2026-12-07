from http.server import BaseHTTPRequestHandler
import json
import time
import urllib.parse
import urllib.request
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
            self._send_json({"ok": False, "network_lost": False, "error": f"خطأ في قراءة الطلب: {str(e)}"})
            return

        base_url = str(body.get('cashier_url') or 'https://agents.ichancy200.com').strip().rstrip('/')
        if not base_url.startswith("http"):
            base_url = "https://" + base_url
        username = str(body.get('cashier_user') or '').strip()
        password = str(body.get('cashier_pass') or '').strip()
        endpoint = str(body.get('endpoint') or '').strip().lstrip('/')
        payload = body.get('payload') if isinstance(body.get('payload'), dict) else {}
        proxy = str(body.get('proxy_url') or '').strip()
        bot_token = str(body.get('bot_token') or '').strip()
        alert_chat_id = str(body.get('alert_chat_id') or '').strip()

        if not username or not password:
            self._send_json({"ok": False, "network_lost": False, "error": "اسم المستخدم أو كلمة سر الكاشيرة فارغة"})
            return

        login_url = f"{base_url}/global/api/User/signIn"
        target_url = f"{base_url}/global/api/{endpoint}"
        login_data = {"username": username, "password": password}

        headers_base = {
            "Accept": "application/json, text/plain, */*",
            "Content-Type": "application/json",
            "Origin": base_url,
            "Referer": f"{base_url}/",
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
            "Accept-Language": "ar,en-US;q=0.9,en;q=0.8",
            "Cache-Control": "no-cache",
            "Pragma": "no-cache"
        }

        cache_key = f"{base_url}|{username}|{proxy}"
        proxies = {"http": proxy, "https": proxy} if proxy else None

        def notify_cashier_state(msg_txt):
            if bot_token and alert_chat_id:
                try:
                    tg_url = f"https://api.telegram.org/bot{bot_token}/sendMessage"
                    data_enc = urllib.parse.urlencode({
                        "chat_id": alert_chat_id,
                        "text": msg_txt,
                        "parse_mode": "HTML"
                    }).encode("utf-8")
                    req_obj = urllib.request.Request(tg_url, data=data_enc, method="POST")
                    urllib.request.urlopen(req_obj, timeout=6)
                except Exception:
                    pass

        def extract_token(resp_obj):
            if not resp_obj or not resp_obj.text:
                return ""
            try:
                j = resp_obj.json()
                if isinstance(j, dict):
                    return str(
                        (j.get("result") or {}).get("token")
                        or (j.get("data") or {}).get("token")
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

        def parse_main_wallet(data):
            if not isinstance(data, dict):
                return None, "NPS"
            res = data.get("result")
            if isinstance(res, list):
                main = next((r for r in res if isinstance(r, dict) and r.get("main")), res[0] if res else None)
            elif isinstance(res, dict):
                main = res
            else:
                main = data
            if not isinstance(main, dict):
                return None, "NPS"
            bal = main.get("balance")
            if bal is None:
                bal = main.get("availableBalance")
            cur = str(main.get("currencyCode") or main.get("currency") or "NPS")
            try:
                return (float(bal) if bal is not None else None), cur
            except Exception:
                return None, cur

        def open_fresh_session():
            sess = cffi_requests.Session(impersonate="chrome124")
            try:
                sess.get(f"{base_url}/", headers=headers_base, proxies=proxies, timeout=10)
            except Exception:
                pass
            r_login = sess.post(login_url, json=login_data, headers=headers_base, proxies=proxies, timeout=14)
            if r_login.status_code != 200:
                return None, "", f"فشل تسجيل الدخول للكاشيرة (HTTP {r_login.status_code})"
            tok = extract_token(r_login)
            return sess, tok, ""

        def exec_with_session(sess, tok, ep_name, pl_dict, allow_relogin=True):
            req_url = f"{base_url}/global/api/{ep_name.lstrip('/')}"
            req_headers = dict(headers_base)
            if tok:
                req_headers["Authorization"] = f"Bearer {tok}"

            try:
                r_req = sess.post(req_url, json=pl_dict, headers=req_headers, proxies=proxies, timeout=14)
                if r_req.status_code in (401, 403) and allow_relogin:
                    new_sess, new_tok, l_err = open_fresh_session()
                    if new_sess:
                        SESSION_CACHE[cache_key] = {"sess": new_sess, "token": new_tok, "down_notified": False}
                        return exec_with_session(new_sess, new_tok, ep_name, pl_dict, allow_relogin=False)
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
                return {"ok": False, "network_lost": True, "error": str(ex)[:140]}

        cached = SESSION_CACHE.get(cache_key)
        sess = cached.get("sess") if isinstance(cached, dict) else None
        tok = cached.get("token", "") if isinstance(cached, dict) else ""
        was_down = bool(cached.get("down_notified")) if isinstance(cached, dict) else False

        if sess is None:
            sess, tok, login_err = open_fresh_session()
            if sess is None:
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
                            self._send_json({
                                "ok": True,
                                "network_lost": False,
                                "data": d_q,
                                "elapsed_ms": int((time.time() - t0) * 1000)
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

                if not was_down:
                    SESSION_CACHE[cache_key] = {"sess": None, "token": "", "down_notified": True}
                    notify_cashier_state(f"⚠️ <b>انقطاع الاتصال بالكاشيرة</b>\nالسبب: <code>{login_err}</code>")

                self._send_json({
                    "ok": False,
                    "network_lost": False,
                    "error": login_err or "تعذر فتح جلسة مع الكاشيرة",
                    "elapsed_ms": int((time.time() - t0) * 1000)
                })
                return

            SESSION_CACHE[cache_key] = {"sess": sess, "token": tok, "down_notified": False}
            if was_down:
                notify_cashier_state("✅ <b>عادت الكاشيرة للاتصال بنجاح</b>")

        result = exec_with_session(sess, tok, endpoint, payload, allow_relogin=True)

        if not result.get("ok") and result.get("network_lost"):
            if not was_down:
                SESSION_CACHE[cache_key]["down_notified"] = True
                notify_cashier_state("⚠️ <b>انقطاع الاتصال بالكاشيرة أثناء تنفيذ طلب</b>")

            if endpoint in ("Player/depositToPlayer", "Player/withdrawFromPlayer"):
                player_id = str(payload.get("playerId") or "")
                poll_balances = []
                for wait_sec in (1.5, 3.0, 5.0):
                    time.sleep(wait_sec)
                    chk = exec_with_session(sess, tok, "Player/getPlayerBalanceById", {"playerId": player_id}, allow_relogin=True)
                    if chk.get("ok") and isinstance(chk.get("data"), dict):
                        p_bal, _ = parse_main_wallet(chk["data"])
                        if p_bal is not None:
                            poll_balances.append(p_bal)
                result["poll_balances"] = poll_balances
        else:
            if was_down and isinstance(SESSION_CACHE.get(cache_key), dict):
                SESSION_CACHE[cache_key]["down_notified"] = False
                notify_cashier_state("✅ <b>عادت الكاشيرة للاتصال بنجاح</b>")

        result["elapsed_ms"] = int((time.time() - t0) * 1000)
        self._send_json(result)

    def _send_json(self, obj):
        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.end_headers()
        self.wfile.write(json.dumps(obj, ensure_ascii=False).encode("utf-8"))
