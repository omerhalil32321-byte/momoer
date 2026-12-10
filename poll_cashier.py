import time
import urllib.request
import urllib.error

URL = "https://momoer-bice.vercel.app/?cron_poll=1"
INTERVAL = 10  # بين 5 و15 ثانية

while True:
    t0 = time.time()
    try:
        req = urllib.request.Request(URL, headers={"User-Agent": "CashierPoller/1.0"})
        with urllib.request.urlopen(req, timeout=15) as resp:
            body = resp.read().decode("utf-8", errors="ignore")
            print(f"[{time.strftime('%H:%M:%S')}] HTTP {resp.status} -> {body[:200]}")
    except urllib.error.URLError as e:
        print(f"[{time.strftime('%H:%M:%S')}] خطأ اتصال: {e}")
    except Exception as e:
        print(f"[{time.strftime('%H:%M:%S')}] خطأ: {e}")

    elapsed = time.time() - t0
    time.sleep(max(0.2, INTERVAL - elapsed))
