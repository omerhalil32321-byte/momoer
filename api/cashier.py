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
        proxy    = body.get('proxy_url', '')
        proxies  = {'http': proxy, 'https': proxy} if proxy else None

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

        result = {"ok": False, "error": "تعذر الاتصال بالكاشيرة"}

        # المحاولة الأولى: curl_cffi (الأقوى ضد Cloudflare)
        try:
            sess = cffi_requests.Session(impersonate="chrome124")
            r_login = sess.post(login_url, json=login_data, headers=common_headers, proxies=proxies, timeout=15)
            if r_login.status_code == 200:
                login_json = r_login.json()
                token = login_json.get('result', {}).get('token', '')
                req_headers = dict(common_headers)
                if token:
                    req_headers['Authorization'] = f'Bearer {token}'
                r_req = sess.post(target_url, json=payload, headers=req_headers, proxies=proxies, timeout=15)
                data = r_req.json() if r_req.text else {}
                if 200 <= r_req.status_code < 300 and not (data.get('notification') and data['notification'][0].get('isError')):
                    result = {"ok": True, "data": data, "method": "curl_cffi"}
                else:
                    err = data.get('notification', [{}])[0].get('content') or data.get('message') or f"HTTP {r_req.status_code}"
                    result = {"ok": False, "error": err}
            else:
                raise Exception(f"HTTP {r_login.status_code}")
        except Exception:
            # المحاولة الثانية: cloudscraper
            try:
                scraper = cloudscraper.create_scraper(browser={'browser': 'chrome', 'platform': 'windows', 'mobile': False})
                r_login = scraper.post(login_url, json=login_data, headers=common_headers, proxies=proxies, timeout=15)
                if r_login.status_code == 200:
                    login_json = r_login.json()
                    token = login_json.get('result', {}).get('token', '')
                    req_headers = dict(common_headers)
                    if token:
                        req_headers['Authorization'] = f'Bearer {token}'
                    r_req = scraper.post(target_url, json=payload, headers=req_headers, proxies=proxies, timeout=15)
                    data = r_req.json() if r_req.text else {}
                    if 200 <= r_req.status_code < 300 and not (data.get('notification') and data['notification'][0].get('isError')):
                        result = {"ok": True, "data": data, "method": "cloudscraper"}
                    else:
                        err = data.get('notification', [{}])[0].get('content') or data.get('message') or f"HTTP {r_req.status_code}"
                        result = {"ok": False, "error": err}
                else:
                    result = {"ok": False, "error": f"HTTP {r_login.status_code} (السيرفر محجوب من Cloudflare - أضف بروكسي)"}
            except Exception as e2:
                result = {"ok": False, "error": str(e2)}

        self.send_response(200)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.end_headers()
        self.wfile.write(json.dumps(result, ensure_ascii=False).encode('utf-8'))
