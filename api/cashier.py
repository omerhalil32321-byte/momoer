from http.server import BaseHTTPRequestHandler
import json
import cloudscraper
from curl_cffi import requests as cffi_requests

class handler(BaseHTTPRequestHandler):
    def do_POST(self):
        length = int(self.headers.get('Content-Length', 0))
        body = json.loads(self.rfile.read(length).decode('utf-8'))

        base_url = body.get('cashier_url', 'https://agents.ichancy200.com').rstrip('/')
        username = body.get('cashier_user', '')
        password = body.get('cashier_pass', '')
        endpoint = body.get('endpoint', '').lstrip('/')
        payload  = body.get('payload', {})
        proxy    = body.get('proxy_url', '').strip()

        login_url = f"{base_url}/global/api/User/signIn"
        target_url = f"{base_url}/global/api/{endpoint}"
        login_data = {"username": username, "password": password}

        common_headers = {
            "Accept": "application/json, text/plain, */*",
            "Content-Type": "application/json",
            "Origin": base_url,
            "Referer": f"{base_url}/",
            "Accept-Language": "en-US,en;q=0.9,ar;q=0.8"
        }

        def try_connect(use_proxy):
            proxies = {'http': proxy, 'https': proxy} if (use_proxy and proxy) else None
            # المحاولة بـ curl_cffi مع زيارة الصفحة الرئيسية أولاً
            try:
                sess = cffi_requests.Session(impersonate="chrome124")
                sess.get(f"{base_url}/", proxies=proxies, timeout=10)
                r_login = sess.post(login_url, json=login_data, headers=common_headers, proxies=proxies, timeout=15)
                if r_login.status_code == 200:
                    token = r_login.json().get('result', {}).get('token', '')
                    req_headers = dict(common_headers)
                    if token:
                        req_headers['Authorization'] = f'Bearer {token}'
                    r_req = sess.post(target_url, json=payload, headers=req_headers, proxies=proxies, timeout=15)
                    data = r_req.json() if r_req.text else {}
                    if 200 <= r_req.status_code < 300 and not (data.get('notification') and data['notification'][0].get('isError')):
                        return {"ok": True, "data": data, "method": "curl_cffi"}
                    err = data.get('notification', [{}])[0].get('content') or data.get('message') or f"HTTP {r_req.status_code}"
                    return {"ok": False, "error": err}
            except Exception:
                pass

            # المحاولة بـ cloudscraper مع زيارة الصفحة الرئيسية أولاً
            try:
                scraper = cloudscraper.create_scraper(browser={'browser': 'chrome', 'platform': 'windows', 'mobile': False})
                scraper.get(f"{base_url}/", proxies=proxies, timeout=10)
                r_login = scraper.post(login_url, json=login_data, headers=common_headers, proxies=proxies, timeout=15)
                if r_login.status_code == 200:
                    token = r_login.json().get('result', {}).get('token', '')
                    req_headers = dict(common_headers)
                    if token:
                        req_headers['Authorization'] = f'Bearer {token}'
                    r_req = scraper.post(target_url, json=payload, headers=req_headers, proxies=proxies, timeout=15)
                    data = r_req.json() if r_req.text else {}
                    if 200 <= r_req.status_code < 300 and not (data.get('notification') and data['notification'][0].get('isError')):
                        return {"ok": True, "data": data, "method": "cloudscraper"}
                    err = data.get('notification', [{}])[0].get('content') or data.get('message') or f"HTTP {r_req.status_code}"
                    return {"ok": False, "error": err}
                return {"ok": False, "error": f"HTTP {r_login.status_code} (البروكسي أو السيرفر محجوب من Cloudflare)"}
            except Exception as e2:
                return {"ok": False, "error": str(e2)}

        # يجرب بالبروكسي أولاً، وإذا فشل بـ 403 يجرب بدونه
        result = try_connect(True)
        if not result.get("ok") and proxy:
            alt = try_connect(False)
            if alt.get("ok"):
                result = alt

        self.send_response(200)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.end_headers()
        self.wfile.write(json.dumps(result, ensure_ascii=False).encode('utf-8'))
