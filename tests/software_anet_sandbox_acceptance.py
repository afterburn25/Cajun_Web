"""Real Authorize.net sandbox acceptance.

Manual CI only. Uses sandbox-only endpoints and Authorize.net's documented
sandbox card. Never prints merchant credentials, card data, or opaque nonces.
"""
from __future__ import annotations

from datetime import date, timedelta
from pathlib import Path
import json
import os
import secrets
import sys

from anet_sandbox_runtime import API, exact_amount, gateway as runtime_gateway, load_tokens, required, result_ok

AMOUNT = "1.23"


def gateway(method: str, body: dict, login: str, key: str) -> dict:
    return runtime_gateway(method, body, login, key, "CajunWebPro-sandbox-acceptance/1")


def valid_id(value: str) -> bool:
    return value.isascii() and value.isdigit() and not value.startswith("0")


def verify_subscription(months: int, opaque: dict, run_id: str, login: str, key: str) -> None:
    if months not in (1, 12):
        raise ValueError("Unsupported software subscription cadence")
    # Keep the cadence suffix even when a run ID must be truncated.
    identity = f"{run_id[-13:]}-{months}"
    invoice = f"ARB-{identity}"
    name = f"CajunWebPro SBX {identity}"
    start_date = (date.today() + timedelta(days=2)).isoformat()
    created = gateway(
        "ARBCreateSubscriptionRequest",
        {
            "refId": invoice,
            "subscription": {
                "name": name,
                "paymentSchedule": {
                    "interval": {"length": months, "unit": "months"},
                    "startDate": start_date,
                    "totalOccurrences": 9999,
                },
                "amount": AMOUNT,
                "payment": {"opaqueData": opaque},
                "order": {"invoiceNumber": invoice},
                "billTo": {"firstName": "Sandbox", "lastName": "Test"},
            },
        },
        login,
        key,
    )
    subscription_id = str(created.get("subscriptionId") or "")
    if not result_ok(created) or not valid_id(subscription_id):
        raise RuntimeError("Sandbox ARB subscription creation requires owner reconciliation")

    def readback() -> str:
        response = gateway(
            "ARBGetSubscriptionRequest",
            {"subscriptionId": subscription_id, "includeTransactions": False},
            login,
            key,
        )
        sub = response.get("subscription") or {}
        schedule = sub.get("paymentSchedule") or {}
        interval = schedule.get("interval") or {}
        if (
            not result_ok(response)
            or str(sub.get("name") or "") != name
            or exact_amount(sub.get("amount")) != AMOUNT
            or str(interval.get("length") or "") != str(months)
            or str(interval.get("unit") or "") != "months"
            or str(schedule.get("startDate") or "") != start_date
            or str(schedule.get("totalOccurrences") or "") != "9999"
            or str(sub.get("order", {}).get("invoiceNumber") or "") != invoice
        ):
            raise RuntimeError("Sandbox ARB readback does not match the created subscription contract")
        return str(sub.get("status") or "").lower()

    try:
        if readback() != "active":
            raise RuntimeError("Sandbox ARB subscription has an unexpected initial state")
    finally:
        # A mismatched or failed readback must still clean up the known created ID.
        cancelled = gateway("ARBCancelSubscriptionRequest", {"subscriptionId": subscription_id}, login, key)
        if not result_ok(cancelled):
            raise RuntimeError("Sandbox ARB cleanup cancellation failed")
        if readback() not in {"canceled", "cancelled", "terminated"}:
            raise RuntimeError("Sandbox ARB cancellation was not confirmed by independent readback")


def void_one_time(trans_id: str, run_id: str, login: str, transaction_key: str) -> tuple[str, str]:
    # Best-effort cleanup for the one-time transaction while it is unsettled.
    void_readback = "not_attempted"
    try:
        void = gateway(
            "createTransactionRequest",
            {
                "refId": ("VOID" + run_id)[-20:],
                "transactionRequest": {
                    "transactionType": "voidTransaction",
                    "refTransId": trans_id,
                },
            },
            login,
            transaction_key,
        )
        if result_ok(void):
            void_result = "ok"
            void_details = gateway("getTransactionDetailsRequest", {"transId": trans_id}, login, transaction_key)
            void_tx = void_details.get("transaction") or {}
            void_status = str(void_tx.get("transactionStatus") or "")
            if not result_ok(void_details) or str(void_tx.get("transId") or "") != trans_id or void_status not in {
                "voided", "declined", "couldNotVoid", "settledSuccessfully"
            }:
                raise RuntimeError("Sandbox void readback returned an unrecognized transaction state")
            void_readback = void_status
        else:
            void_result = "not_voidable"
    except Exception:
        void_result = "transport_or_state_error"

    return void_result, void_readback


def main() -> None:
    login = required("ANET_SANDBOX_API_LOGIN_ID")
    transaction_key = required("ANET_SANDBOX_TRANSACTION_KEY")
    handoff = load_tokens(4)
    if len({token["dataValue"] for token in handoff}) != len(handoff):
        raise RuntimeError("Software sandbox requires four distinct one-use nonces")
    tokens = iter(handoff)

    run_id = os.environ.get("GITHUB_RUN_ID") or secrets.token_hex(5)
    invoice = ("CWP-SBX-" + run_id)[-20:]
    ref = ("SBX" + run_id)[-20:]

    # 1) Real browser -> Accept.js -> sandbox nonce.
    opaque = next(tokens)

    # 2) Real sandbox transaction using only the one-use nonce on the server side.
    charge = gateway(
        "createTransactionRequest",
        {
            "refId": ref,
            "transactionRequest": {
                "transactionType": "authCaptureTransaction",
                "amount": AMOUNT,
                "payment": {"opaqueData": opaque},
                "order": {"invoiceNumber": invoice, "description": "CajunWebPro sandbox acceptance"},
            },
        },
        login,
        transaction_key,
    )
    transaction = charge.get("transactionResponse") or {}
    trans_id = str(transaction.get("transId") or "")
    if not result_ok(charge) or str(transaction.get("responseCode") or "") != "1" or not valid_id(trans_id):
        raise RuntimeError("Sandbox transaction was not approved")

    try:
        # 3) Independent readback shape used by production reconciliation.
        details = gateway("getTransactionDetailsRequest", {"transId": trans_id}, login, transaction_key)
        tx = details.get("transaction") or {}
        if (
            not result_ok(details)
            or str(tx.get("transId") or "") != trans_id
            or str(tx.get("order", {}).get("invoiceNumber") or "") != invoice
            or exact_amount(tx.get("authAmount")) != AMOUNT
            or str(tx.get("transactionStatus") or "") not in {"capturedPendingSettlement", "settledSuccessfully"}
        ):
            raise RuntimeError("Sandbox transaction readback does not match the created invoice/amount/status")

    finally:
        # Never leave a known capture waiting for unrelated decline or ARB checks.
        void_result, void_readback = void_one_time(trans_id, run_id, login, transaction_key)

    if (void_result, void_readback) != ("ok", "voided"):
        raise RuntimeError("Sandbox void unconfirmed. Stop and reconcile before further transactions.")

    # 4) Deterministic sandbox decline using Authorize.net's documented
    # general bank-decline ZIP trigger (46282). Use a fresh one-use nonce.
    decline_opaque = next(tokens)
    declined = gateway(
        "createTransactionRequest",
        {
            "refId": ("DECL" + run_id)[-20:],
            "transactionRequest": {
                "transactionType": "authCaptureTransaction",
                "amount": AMOUNT,
                "payment": {"opaqueData": decline_opaque},
                "billTo": {
                    "firstName": "Sandbox",
                    "lastName": "Decline",
                    "address": "1 Test Street",
                    "city": "Test",
                    "state": "CA",
                    "zip": "46282",
                    "country": "US",
                },
                "order": {
                    "invoiceNumber": ("CWP-DECL-" + run_id)[-20:],
                    "description": "CajunWebPro sandbox decline acceptance",
                },
            },
        },
        login,
        transaction_key,
    )
    declined_tx = declined.get("transactionResponse") or {}
    if str(declined_tx.get("responseCode") or "") != "2":
        # An unexpectedly approved negative control is a second known capture.
        # Never retry a request or void a previous capture a second time.
        unexpected = str(declined_tx.get("transId") or "")
        if (result_ok(declined) and str(declined_tx.get("responseCode")) == "1"
                and valid_id(unexpected) and unexpected != trans_id):
            if void_one_time(unexpected, "D" + run_id, login, transaction_key) != ("ok", "voided"):
                raise RuntimeError("Unexpected approval void unconfirmed. Stop and reconcile.")
        raise RuntimeError(
            "Authorize.net documented sandbox decline trigger did not return response code 2"
        )
    if not declined_tx.get("errors") and not declined_tx.get("messages"):
        raise RuntimeError("Sandbox declined transaction did not include a reason payload")

    # Each subscription consumes a different nonce and is closed before the next one.
    for months in (1, 12):
        verify_subscription(months, next(tokens), run_id, login, transaction_key)

    report = {
        "scope": "Authorize.net sandbox only; no live payment processing",
        "accept_js": "sandbox",
        "api_endpoint": API,
        "test_card_source": "Authorize.net sandbox testing guide",
        "tokenization_passed": True,
        "transaction_approved": True,
        "transaction_readback_passed": True,
        "transaction_status": str(tx.get("transactionStatus")),
        "decline_trigger_zip": "46282",
        "decline_response_code": str(declined_tx.get("responseCode")),
        "decline_shape_passed": True,
        "arb_created": True,
        "arb_readback_passed": True,
        "arb_cancelled": True,
        "arb_cancel_readback_passed": True,
        "arb_monthly_interval_months": 1,
        "arb_annual_interval_months": 12,
        "arb_annual_readback_passed": True,
        "arb_annual_cancel_readback_passed": True,
        "one_time_cleanup": void_result,
        "one_time_cleanup_readback": void_readback,
        "credentials_or_nonce_recorded": False,
        "passed": True,
    }
    out = Path("qa/software-anet-sandbox-acceptance.json")
    out.parent.mkdir(exist_ok=True)
    out.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print("Authorize.net real sandbox tokenization / transaction / ARB acceptance: PASS")


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        # Never print environment values, card data, or opaque tokens.
        print(f"Sandbox acceptance failed: {type(exc).__name__}", file=sys.stderr)
        raise SystemExit(1) from None
