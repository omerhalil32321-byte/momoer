from http.server import BaseHTTPRequestHandler
import asyncio
import json
import time
import urllib.parse
import urllib.request
from curl_cffi.requests import AsyncSession

FINGERPRINTS = ["chrome", "safari17_0", "firefox133", "chrome131", "chrome_android"]

P_LOGIN      = "/global/api/User/signIn"
P_PLAYERS    = "/global/api/Statistics/getPlayersStatisticsPro"
P_REGISTER   = "/global/api/Player/registerPlayer"
P_PLAYER_BAL = "/global/api/Player/getPlayerBalanceById"
P_DEPOSIT    = "/global/api/Player/depositToPlayer"
P_WITHDRAW   = "/global/api/Player/withdrawFromPlayer"
P_AGENT_BAL  = "/global/api/Agent/getAgentWallet"

CLIENTS = {}


class CashierError(Exception):
    pass


class CashierUncertain(CashierError):
    pass


class CashierLow(CashierError):
    def __init__(self, balance: float):
        super().__init__(f"رصيد الموقع غير كافٍ ({balance})")
        self.balance = balance


def _ok(data) -> bool:
    return (
        isinstance(data, dict)
        and data.get("status") is not False
        and data.get("result") not in (None, False, "", "ex")
    )


def _notice(data) -> str:
    if isinstance(data, dict):
        notes = data.get("notification") or []
        msgs = [n.get("content") or n.get("message") or "" for n in notes if isinstance(n, dict)]
        if any(msgs):
            return " | ".join(m for m in msgs if m)
        for k in ("message", "error", "msg"):
            if isinstance(data.get(k), str) and data[k]:
                return data[k]
    return ""


def _records(data):
    res = data.get("result") if isinstance(data, dict) else None
    if not isinstance(res, dict) or not isinstance(res.get("records"), list):
        raise CashierError(_notice(data) or "رد غير متوقع عند قراءة اللاعبين")
    return res["records"], int(res.get("totalRecordsCount") or 0)


class CashierClient:
    def __init__(self, url: str, username: str, password: str, parent_id: str = "", currency: str = "NPS", proxy: str = ""):
        self.base = url.rstrip("/")
        if not self.base.startswith("http"):
            self.base = "https://" + self.base
        self.username = username
        self.password = password
        self.parent_id = str(parent_id or "")
        self.currency = currency or "NPS"
        self.proxy = proxy.strip() if proxy else None
        self.session = None
        self.logged_in = False
        self.fp = 0

    async def _session(self) -> AsyncSession:
        if self.session is None:
            proxies = {"http": self.proxy, "https": self.proxy} if self.proxy else None
            self.session = AsyncSession(
                impersonate=FINGERPRINTS[self.fp % len(FINGERPRINTS)],
                timeout=25,
                proxies=proxies,
            )
        return self.session

    async def close(self):
        if self.session is not None:
            try:
                await self.session.close()
            except Exception:
                pass
        self.session = None
        self.logged_in = False

    async def _post(self, path: str, payload: dict, money: bool = False):
        last_exc = None
        for _ in range(len(FINGERPRINTS)):
            s = await self._session()
            try:
                r = await s.post(
                    f"{self.base}{path}",
                    json=payload,
                    timeout=25 if money else 8,
                    headers={
                        "Origin": self.base,
                        "Referer": f"{self.base}/",
                        "Accept": "application/json, text/plain, */*",
                    },
                )
            except Exception as exc:
                await self.close()
                raise CashierUncertain(f"تعذر الاتصال: {exc.__class__.__name__}")

            low = (r.text or "").lower()
            blocked = r.status_code in (403, 429, 503) and (
                "just a moment" in low or "cloudflare" in low or bool(r.headers.get("cf-mitigated"))
            )
            if blocked:
                self.fp += 1
                await self.close()
                continue

            if r.status_code >= 500:
                if money:
                    raise CashierUncertain(f"خطأ بعد عملية مالية (HTTP {r.status_code})")
                raise CashierError(f"خطأ من الموقع (HTTP {r.status_code})")

            try:
                return r.json()
            except Exception as exc:
                last_exc = exc
                if money:
                    raise CashierUncertain(f"رد غير مفهوم بعد عملية مالية (HTTP {r.status_code})")
                raise CashierError(f"رد غير متوقع (HTTP {r.status_code})")

        if last_exc:
            raise CashierError(str(last_exc))
        raise CashierError("الموقع حاجب السيرفر (Cloudflare) — استعمل بروكسي سكني")

    async def login(self):
        last = CashierError("فشل تسجيل الدخول")
        for attempt in range(3):
            if attempt:
                await self.close()
                await asyncio.sleep(2 * attempt)
            try:
                data = await self._post(P_LOGIN, {"username": self.username, "password": self.password})
            except CashierError as exc:
                last = exc
                continue
            if _ok(data):
                self.logged_in = True
                return
            raise CashierError(_notice(data) or "الموقع رفض اسم المستخدم أو كلمة السر")
        raise last

    async def call(self, path: str, payload: dict, read_only: bool = False):
        if not self.logged_in:
            await self.login()
        try:
            data = await self._post(path, payload, money=not read_only)
        except CashierUncertain:
            if not read_only:
                raise
            await self.login()
            data = await self._post(path, payload)

        if _ok(data):
            return data

        if not read_only:
            if isinstance(data, dict) and data.get("result") == "ex":
                raise CashierError("الموقع رفض العملية — غالباً رصيد الكاشيرة ما بيكفي")
            raise CashierError(_notice(data) or "الموقع رفض العملية")

        await self.login()
        data = await self._post(path, payload)
        if not _ok(data):
            raise CashierError(_notice(data) or "الموقع رفض الطلب")
        return data

    async def find_player(self, login_name: str):
        data = await self.call(
            P_PLAYERS,
            {
                "start": 0,
                "limit": 10,
                "filter": {"username": {"action": "=", "value": login_name, "valueLabel": login_name}},
            },
            read_only=True,
        )
        records, _ = _records(data)
        for rec in records:
            if str(rec.get("username", "")) == login_name:
                pid = str(rec.get("playerId") or rec.get("id") or "")
                return pid or None
        return None

    async def register_player(self, login_name: str, password: str, email_domain: str = "player.local"):
        await self.call(
            P_REGISTER,
            {
                "player": {
                    "email": f"{login_name}@{email_domain}",
                    "password": password,
                    "parentId": self.parent_id,
                    "login": login_name,
                }
            },
        )
        try:
            return await self.find_player(login_name)
        except CashierError:
            return None

    async def player_wallet(self, player_id: str):
        data = await self.call(P_PLAYER_BAL, {"playerId": str(player_id)}, read_only=True)
        res = data.get("result")
        rows = res if isinstance(res, list) else ([res] if isinstance(res, dict) else [])
        main = next((r for r in rows if isinstance(r, dict) and r.get("main")), rows[0] if rows else None)
        if not isinstance(main, dict) or main.get("balance") is None:
            return None, self.currency
        return float(main["balance"]), str(main.get("currencyCode") or self.currency)

    async def agent_balance(self):
        try:
            data = await self.call(P_AGENT_BAL, {}, read_only=True)
            res = data.get("result") if isinstance(data, dict) else None
            if isinstance(res, dict) and res.get("balance") is not None:
                return float(res["balance"])
            return None
        except (CashierError, KeyError, TypeError, ValueError):
            return None

    async def move_verified(self, player_id: str, amount: float):
        before, cur = await self.player_wallet(player_id)
        if amount < 0 and before is not None and before + amount < -0.001:
            raise CashierLow(before)
        payload = {
            "amount": amount,
            "comment": None,
            "playerId": str(player_id),
            "currencyCode": cur,
            "currency": cur,
            "moneyStatus": 5,
        }
        last_exc = None
        try:
            await self.call(P_DEPOSIT if amount > 0 else P_WITHDRAW, payload)
            return
        except CashierUncertain as exc:
            if before is None:
                raise
            last_exc = exc

        for wait in (1.5, 3, 5):
            await asyncio.sleep(wait)
            try:
                after, _ = await self.player_wallet(player_id)
            except CashierError as exc:
                last_exc = exc
                continue
            if after is None:
                continue
            if abs((after - before) - amount) < 0.01:
                return
            if abs(after - before) < 0.01:
                raise CashierError("العملية ما تمت")

        raise CashierUncertain(f"ما قدرت أتأكد: {last_exc}")


def get_client(key: str, base_url: str, username: str, password: str, parent_id: str, currency: str, proxy: str) -> CashierClient:
    client = CLIENTS.get(key)
    if client is None or client.base != base_url or client.username != username or client.password != password or client.proxy != proxy:
        client = CashierClient(base_url, username, password, parent_id, currency, proxy)
        CLIENTS[key] = client
    return client


def send_tg_alert(bot_token: str, chat_id: str, text: str):
    if not bot_token or not chat_id:
        return
    try:
        url = f"https://api.telegram.org/bot{bot_token}/sendMessage"
        data = urllib.parse.urlencode({"chat_id": chat_id, "text": text, "parse_mode": "HTML"}).encode("utf-8")
        req = urllib.request.Request(url, data=data, method="POST")
        urllib.request.urlopen(req, timeout=6)
    except Exception:
        pass


async def dispatch_action(body: dict) -> dict:
    base_url = str(body.get("cashier_url") or "https://agents.ichancy.com").strip()
    username = str(body.get("cashier_user") or "").strip()
    password = str(body.get("cashier_pass") or "").strip()
    parent_id = str(body.get("parent_id") or "").strip()
    currency = str(body.get("currency") or "NPS").strip() or "NPS"
    proxy = str(body.get("proxy_url") or "").strip()
    action = str(body.get("action") or "").strip()
    payload = body.get("payload") if isinstance(body.get("payload"), dict) else {}
    bot_token = str(body.get("bot_token") or "").strip()
    alert_chat_id = str(body.get("alert_chat_id") or "").strip()

    if not username or not password:
        return {"ok": False, "error_type": "error", "error": "بيانات الكاشيرة غير مكتملة"}

    key = f"{base_url}|{username}|{proxy}"
    cash = get_client(key, base_url, username, password, parent_id, currency, proxy)

    try:
        if action == "agent_balance":
            bal = await cash.agent_balance()
            return {"ok": True, "balance": bal}

        if action == "player_wallet":
            pid = str(payload.get("player_id") or "")
            bal, cur = await cash.player_wallet(pid)
            return {"ok": True, "balance": bal, "currency": cur}

        if action == "find_player":
            login_name = str(payload.get("login") or "")
            pid = await cash.find_player(login_name)
            return {"ok": True, "player_id": pid}

        if action == "register_player":
            login_name = str(payload.get("login") or "")
            pwd = str(payload.get("password") or "")
            domain = str(payload.get("email_domain") or "player.local")
            pid = await cash.register_player(login_name, pwd, domain)
            return {"ok": True, "player_id": pid}

        if action == "move_verified":
            pid = str(payload.get("player_id") or "")
            amt = float(payload.get("amount") or 0)
            await cash.move_verified(pid, amt)
            return {"ok": True}

        endpoint = str(body.get("endpoint") or "").strip().lstrip("/")
        if endpoint:
            data = await cash.call(f"/global/api/{endpoint}", payload, read_only=bool(body.get("read_only")))
            return {"ok": True, "data": data}

        return {"ok": False, "error_type": "error", "error": "إجراء غير معروف"}

    except CashierLow as exc:
        return {"ok": False, "error_type": "low", "balance": exc.balance, "error": str(exc)}
    except CashierUncertain as exc:
        send_tg_alert(bot_token, alert_chat_id, f"⚠️ <b>انقطاع أثناء عملية الكاشيرة</b>\n<code>{str(exc)}</code>")
        return {"ok": False, "error_type": "uncertain", "error": str(exc)}
    except CashierError as exc:
        return {"ok": False, "error_type": "error", "error": str(exc)}
    except Exception as exc:
        return {"ok": False, "error_type": "error", "error": str(exc)}


class handler(BaseHTTPRequestHandler):
    def do_POST(self):
        t0 = time.time()
        try:
            length = int(self.headers.get("Content-Length", 0))
            raw = self.rfile.read(length).decode("utf-8") if length > 0 else "{}"
            body = json.loads(raw)
        except Exception as exc:
            self._send({"ok": False, "error": f"طلب غير صالح: {exc}"})
            return

        res = asyncio.run(dispatch_action(body))
        res["elapsed_ms"] = int((time.time() - t0) * 1000)
        self._send(res)

    def _send(self, obj: dict):
        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.end_headers()
        self.wfile.write(json.dumps(obj, ensure_ascii=False).encode("utf-8"))
