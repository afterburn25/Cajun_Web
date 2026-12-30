"""Offline regressions for the fresh-runner Authorize.net sandbox boundary."""
from pathlib import Path
from tempfile import TemporaryDirectory
from unittest.mock import patch
import json
import os
import subprocess
import sys

import anet_sandbox_runtime as runtime


checks = []


def check(name, condition):
    checks.append(name)
    if not condition:
        raise AssertionError(name)


def denied(name, callback):
    try:
        callback()
    except (RuntimeError, ValueError, json.JSONDecodeError):
        checks.append(name)
    else:
        raise AssertionError(name)


token = {"dataDescriptor": "COMMON.ACCEPT.INAPP.PAYMENT", "dataValue": "opaque-token-123"}
with TemporaryDirectory(prefix="cwp-sandbox-runtime-") as directory:
    path = Path(directory) / "tokens.json"
    path.write_text(json.dumps({"tokens": [token, token]}) + "\n", encoding="utf-8")
    with patch.dict(os.environ, {"ANET_SANDBOX_TOKEN_FILE": str(path)}, clear=True):
        check("Exact opaque-token handoff accepted", runtime.load_tokens(2) == [token, token])
        denied("Unexpected token count rejected", lambda: runtime.load_tokens(1))
        path.write_text(json.dumps({"tokens": [token], "extra": True}), encoding="utf-8")
        denied("Unexpected handoff field rejected", lambda: runtime.load_tokens(1))
        path.write_text(json.dumps({"tokens": [{**token, "dataValue": "bad\nvalue"}]}), encoding="utf-8")
        denied("Control character in opaque token rejected", lambda: runtime.load_tokens(1))
        path.write_bytes(b"x" * 65537)
        denied("Oversized token handoff rejected", lambda: runtime.load_tokens(1))


class Response:
    status = 200

    def __init__(self, url=runtime.API):
        self.url = url

    def __enter__(self):
        return self

    def __exit__(self, *args):
        return False

    def geturl(self):
        return self.url

    def read(self):
        return b'\xef\xbb\xbf{"messages":{"resultCode":"Ok"}}'


class Opener:
    def __init__(self, response):
        self.response = response
        self.request = None

    def open(self, request, timeout):
        self.request = request
        check("Finite sandbox timeout retained", timeout == 30)
        return self.response


opener = Opener(Response())
with patch.object(runtime, "build_opener", return_value=opener):
    reply = runtime.gateway("testRequest", {"refId": "fixed"}, "login", "key", "contract/1")
check("Standard-library sandbox envelope accepted", runtime.result_ok(reply))
check("Only sandbox API endpoint requested", opener.request.full_url == runtime.API)
check("Sandbox request is POST", opener.request.get_method() == "POST")
payload = json.loads(opener.request.data.decode("utf-8"))
check("Authentication stays inside exact request method", payload == {"testRequest": {"merchantAuthentication": {"name": "login", "transactionKey": "key"}, "refId": "fixed"}})

with patch.object(runtime, "build_opener", return_value=Opener(Response("https://example.invalid/redirect"))):
    denied("Redirected sandbox response rejected", lambda: runtime.gateway("testRequest", {}, "login", "key", "contract/1"))

root = Path(__file__).resolve().parents[1]
with TemporaryDirectory(prefix="cwp-sandbox-tokenizer-") as directory:
    output = Path(directory) / "must-not-exist.json"
    refused = subprocess.run(
        [sys.executable, str(root / "tests" / "anet_sandbox_tokenize.py"), "--count", "1", "--output", str(output)],
        env={
            **os.environ,
            "ANET_SANDBOX_API_LOGIN_ID": "public-login",
            "ANET_SANDBOX_PUBLIC_CLIENT_KEY": "public-client-key",
            "ANET_SANDBOX_TRANSACTION_KEY": "must-not-reach-browser-code",
        },
        capture_output=True,
        text=True,
    )
    check("Tokenizer refuses transaction key before importing browser dependencies", refused.returncode != 0 and "must not receive" in refused.stderr and not output.exists())

# Offline only. The sandbox gateway is replaced before either cadence is exercised.
import software_anet_sandbox_acceptance as software


def subscription_fixture(months, *, corrupt=False, uncancelled=False, unavailable=False, final='canceled'):
    actions = []
    subscription = {}
    success = {"messages": {"resultCode": "Ok"}}

    def gateway(method, body, login, key):
        actions.append(method)
        if method == "ARBCreateSubscriptionRequest":
            subscription.update(body["subscription"])
            check("Fresh nonce is used for the exact cadence", subscription["payment"]["opaqueData"] == token
                  and subscription["paymentSchedule"]["interval"] == {"length": months, "unit": "months"})
            check("Invoice identity retains the cadence suffix", body["refId"].endswith(f"-{months}")
                  and len(body["refId"]) <= 20 and body["refId"] == subscription["order"]["invoiceNumber"])
            return {**success, "subscriptionId": "123"}
        check("Readback and cleanup are bound to the created subscription", body["subscriptionId"] == "123")
        if method == "ARBCancelSubscriptionRequest":
            return success
        if unavailable and len(actions) == 2:
            raise RuntimeError("Unavailable readback")
        response = json.loads(json.dumps(subscription))
        response["status"] = "active" if uncancelled or len(actions) == 2 else final
        if corrupt and len(actions) == 2:
            response["paymentSchedule"]["interval"]["length"] = 1
        return {**success, "subscription": response}

    with patch.object(software, "gateway", gateway):
        def exercise():
            software.verify_subscription(months, token, "12345678901234567890", "fake-login", "fake-key")
        if corrupt or uncancelled or unavailable or final != "canceled":
            denied("Invalid sandbox subscription evidence fails closed", exercise)
        else:
            exercise()
    check("One creation, one cancellation, independent reads, no retry", actions == [
        "ARBCreateSubscriptionRequest", "ARBGetSubscriptionRequest",
        "ARBCancelSubscriptionRequest", "ARBGetSubscriptionRequest"])


subscription_fixture(1)
subscription_fixture(12)
subscription_fixture(12, final="terminated")
subscription_fixture(1, final="cancelled")
subscription_fixture(12, final="CANCELED")
subscription_fixture(12, corrupt=True)
subscription_fixture(12, uncancelled=True)
subscription_fixture(12, unavailable=True)
with patch.object(software, "required", return_value="fixture"), \
        patch.object(software, "load_tokens", return_value=[token] * 4) as load, \
        patch.object(software, "gateway", side_effect=AssertionError("Unexpected gateway call")):
    denied("Duplicates are refused before any gateway request", software.main)
    check("Software handoff requests four tokens", load.call_args.args == (4,))


# An approved capture must be cleaned up even when the first details read fails.
fresh = [{**token, "dataValue": f"opaque-test-{i}"} for i in range(4)]
approved = {"messages": {"resultCode": "Ok"}, "transactionResponse": {"responseCode": "1", "transId": "123"}}
with patch.object(software, "required", return_value="fixture"), \
        patch.object(software, "load_tokens", return_value=fresh), \
        patch.object(software, "gateway", side_effect=[approved, RuntimeError("unavailable"), approved,
                    {"messages": {"resultCode": "Ok"}, "transaction": {"transId": "123", "transactionStatus": "voided"}}]) as api:
    denied("A failed transaction readback cannot yield passing evidence", software.main)
    check("One-time cleanup still uses the approved capture only", api.call_count == 4
          and api.call_args_list[2].args[1]["transactionRequest"] == {
              "transactionType": "voidTransaction", "refTransId": "123"}
          and api.call_args_list[3].args[1] == {"transId": "123"})


for invalid in ("", "0", "000", "0123", "-123", "12.3", "\u0661"):
    check("Reject ambiguous gateway identity " + repr(invalid), not software.valid_id(invalid))

# Do not start another operation after an uncertain void. If the negative
# control itself captures, clean up only its own newly approved transaction.
ok = {"messages": {"resultCode": "Ok"}}
details = {**ok, "transaction": {"transId": "123", "order": {"invoiceNumber": "CWP-SBX-5678"},
           "transactionStatus": "capturedPendingSettlement", "authAmount": "1.23"}}
for status, second, expected_voids in [
    ("couldNotVoid", None, ["123"]), ("settledSuccessfully", None, ["123"]),
    ("voided", "123", ["123"]), ("voided", "456", ["123", "456"]),
]:
    replies = [approved, details, approved, {**ok, "transaction": {"transId": "123", "transactionStatus": status}}]
    if second:
        replies.append({**ok, "transactionResponse": {"responseCode": "1", "transId": second}})
        if second != "123":
            replies.extend([approved, {**ok, "transaction": {"transId": second, "transactionStatus": "voided"}}])
    with patch.dict(software.os.environ, {"GITHUB_RUN_ID": "5678"}), \
            patch.object(software, "required", return_value="fixture"), \
            patch.object(software, "load_tokens", return_value=fresh), \
            patch.object(software, "gateway", side_effect=replies) as api:
        denied("Unresolved cleanup or false decline cannot pass", software.main)
        voids = [call.args[1]["transactionRequest"]["refTransId"] for call in api.call_args_list
                 if call.args[1].get("transactionRequest", {}).get("transactionType") == "voidTransaction"]
        check("Only distinct approved captures are voided once", voids == expected_voids and api.call_count == len(replies))


with TemporaryDirectory() as folder:
    previous = Path.cwd()
    try:
        os.chdir(folder)
        for phase in ("capture_void", "monthly"):
            replies = [approved, details, approved, {**ok, "transaction": {
                "transId": "123", "transactionStatus": "couldNotVoid" if phase == "capture_void" else "voided"}}]
            if phase != "capture_void":
                replies.append({"transactionResponse": {"responseCode": "2", "errors": ["fixture"]}})
                replies.extend([{**ok, "subscriptionId": "1"}, {}, RuntimeError("private response")])
            with patch.dict(software.os.environ, {"GITHUB_RUN_ID": "5678"}), \
                    patch.object(software, "required", return_value="fixture"), \
                    patch.object(software, "load_tokens", return_value=fresh), \
                    patch.object(software, "gateway", side_effect=replies) as api:
                check("Failure is terminal", software.execute() == 1 and api.call_count == len(replies))
                data = json.loads(Path("qa/software-anet-sandbox-acceptance.json").read_text())
                check("Only cleanup classification survives", data == {"passed": False,
                      "credentials_or_nonce_recorded": False, "failure_phase": phase, "cleanup_state": "unconfirmed"})
    finally:
        os.chdir(previous)


for name in ("software_anet_sandbox_acceptance.py", "finance_anet_sandbox_acceptance.py"):
    source = (root / "tests" / name).read_text(encoding="utf-8")
    check(name + " has no browser dependency", "playwright" not in source and "requests" not in source)
    check(name + " does not receive public browser key", "ANET_SANDBOX_PUBLIC_CLIENT_KEY" not in source)

print(f"Authorize.net sandbox isolated-runtime contract: PASS ({len(checks)} checks)")
