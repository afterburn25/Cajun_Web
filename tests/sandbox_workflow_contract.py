"""Regression pins for reviewed sandbox workflow and credential-boundary bytes."""
import base64
import json
import os
import subprocess
import sys
import tempfile
import textwrap
from hashlib import sha256
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
CHECKOUT = "actions/checkout@11d5960a326750d5838078e36cf38b85af677262"
UPLOAD = "actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02"
DOWNLOAD = "actions/download-artifact@d3f86a106a0bac45b974a628896c90dbdf5c8093"
REVIEWED_FILES = {
    ".github/workflows/software-authorize-sandbox.yml": "bb0c659f6372914c41d857f3b43901e06ab258b9bf528a794c613034126a1f25",
    ".github/workflows/license-financing-authorize-sandbox.yml": "16141d459e7b2de6881dbc0f6fb992bfdc4ca567fe36d74e0409db903677fa85",
    ".github/workflows/sandbox-workflow-security.yml": "4ab277ea2d9d50387093d4202c18b299cddab6e54fbe93f95e4842d0ad7d6175",
    "tests/software_anet_sandbox_acceptance.py": "6035f424d0cc71e6772a38203318b56f73b2cd5e7b563a96c3ee7c4cbd08d100",
    "tests/finance_anet_sandbox_acceptance.py": "685e9e27e4ee727624dab859b9b44715ec5214e09474e08e53efc58797c867d3",
    "tests/anet_sandbox_runtime.py": "df4ba0e1696ee7a7457c84ed28276a2dbe143bf39e36d56b5372150998215e81",
    "tests/anet_sandbox_tokenize.py": "f7cf297d49527f0d83759f4fecf5c35e68f18ecd07f8bc86493f03233fbff400",
    "tests/anet_sandbox_runtime_contract.py": "26b521f60f61ee3e8399868e819aec7000a5ea2327a405049d77b958fb1e7c3e",
    "tests/anet_sandbox_handoff.py": "119271c703634e3da7fb4cda7b87e324e547ad46612bb6237da093713dd2de45",
}
WORKFLOWS = {
    "software-authorize-sandbox.yml": "  authorize-sandbox:\n",
    "license-financing-authorize-sandbox.yml": "  finance-sandbox:\n",
}


for name, expected in REVIEWED_FILES.items():
    actual = sha256((ROOT / name).read_bytes()).hexdigest()
    if actual != expected:
        raise AssertionError(f"{name} differs from reviewed sandbox source; review before updating its pin")

for name, gateway_marker in WORKFLOWS.items():
    source = (ROOT / ".github" / "workflows" / name).read_text(encoding="utf-8")
    required = [
        "workflow_dispatch:",
        "sandbox-dispatch-boundary:",
        "test \"$DISPATCH_REF\" = 'refs/heads/main'",
        "  sandbox-tokenize:\n",
        "environment: authorize-net-sandbox",
        "playwright==1.64.1",
        CHECKOUT,
        UPLOAD,
        "tests/anet_sandbox_handoff.py",
        "sandbox-evidence:",
        "GH_READ_TOKEN:",
        "retention-days: 1",
        gateway_marker,
        "ANET_SANDBOX_TOKEN_FILE:",
        "cancel-in-progress: false",
    ]
    missing = [value for value in required if value not in source]
    if missing:
        raise AssertionError(f"{name} lost sandbox workflow boundary: {missing}")
    token_job, gateway_job = source.split(gateway_marker, 1)
    if "\n  sandbox-evidence:\n" not in gateway_job:
        raise AssertionError(f"{name} omits independent evidence runner")
    key_job, evidence_job = gateway_job.split("\n  sandbox-evidence:\n", 1)
    if "      - uses:" in key_job or "uses: actions/" in key_job:
        raise AssertionError(f"{name} executes downloaded Actions on the transaction-key runner")
    if "ANET_SANDBOX_TRANSACTION_KEY:" not in key_job or "actions: read" not in key_job:
        raise AssertionError(f"{name} lost protected credential or read-only artifact boundary")
    if "ANET_SANDBOX_TRANSACTION_KEY" in evidence_job:
        raise AssertionError(f"{name} exposes the transaction key to the artifact-upload runner")
    if "ANET_SANDBOX_TRANSACTION_KEY" in token_job:
        raise AssertionError(f"{name} exposes the transaction key to browser dependency code")
    if "pip install" in gateway_job or "playwright" in gateway_job or "requests" in gateway_job:
        raise AssertionError(f"{name} executes downloaded Python code on the transaction-key runner")
    if "@v4" in source:
        raise AssertionError(f"{name} uses a mutable action tag")

software_workflow = (ROOT / ".github/workflows/software-authorize-sandbox.yml").read_text(encoding="utf-8")
if ("--count 4 --output sandbox-handoff/software-tokens.json" not in software_workflow
        or '"arb_annual_interval_months":12' not in software_workflow
        or '"arb_annual_cancel_readback_passed"' not in software_workflow):
    raise AssertionError("Software acceptance must require both cadences and confirmed annual cleanup")

# Exercise the actual sanitizer with synthetic data and no gateway access.

source = software_workflow.split('path=pathlib.Path("qa/software-anet-sandbox-acceptance.json")', 1)[1]
source = textwrap.dedent('          import base64,json,os,pathlib\n'
                         '          path=pathlib.Path("qa/software-anet-sandbox-acceptance.json")'
                         + source.split('          PY', 1)[0])
gate = textwrap.dedent(software_workflow.split("      - name: Require passing sanitized software evidence", 1)[1]
                       .split("          python3 - <<'PY'"+chr(10), 1)[1].split("          PY", 1)[0])
with tempfile.TemporaryDirectory() as folder:
    path = Path(folder) / "qa" / "software-anet-sandbox-acceptance.json"
    path.parent.mkdir()
    output = Path(folder) / "output"
    for phase in ("capture_void", "monthly", "annual", "private response"):
        path.write_text(json.dumps(dict(passed=False, credentials_or_nonce_recorded=False, failure_phase=phase,
                                        cleanup_state="unconfirmed", raw="exclude")), encoding="utf-8")
        output.write_bytes(b"")
        run = subprocess.run([sys.executable, "-B", "-c", source], cwd=folder,
                             env={**os.environ, "GITHUB_OUTPUT": str(output), "CWP_GATEWAY_RESULT": "failure"},
                             capture_output=True, timeout=15)
        if phase == "private response":
            if not run.returncode or output.read_bytes():
                raise AssertionError("Unexpected diagnostic failure details exported")
            continue
        run.check_returncode()
        data = json.loads(base64.b64decode(output.read_text().strip().split("=", 1)[1], validate=True))
        if data != dict(test="software", job_result="failure", passed=False, failure_phase=phase, cleanup_state="unconfirmed"):
            raise AssertionError("Unsafe or incomplete cleanup report")
        path.write_text(json.dumps(data), encoding="utf-8")
        if not subprocess.run([sys.executable, "-B", "-c", gate], cwd=folder, capture_output=True, timeout=15).returncode:
            raise AssertionError("Failure report passed the workflow")
    for cleanup, readback, status, expected in [
        ("ok", "voided", "valid", True), ("ok", "couldNotVoid", "valid", False),
        ("ok", "settledSuccessfully", "valid", False), ("not_voidable", "not_attempted", "valid", False),
        ("transport_or_state_error", "not_attempted", "valid", False), ("ok", "unknown", "valid", None),
        ("ok", "voided", "missing", None), ("ok", "voided", "wrong-type", None),
        ("ok", "voided", "false", False),
    ]:
        payload = {
            "passed": True, "credentials_or_nonce_recorded": False,
            "tokenization_passed": True, "transaction_approved": True,
            "transaction_readback_passed": True, "decline_shape_passed": True,
            "arb_created": True, "arb_readback_passed": True, "arb_cancelled": True,
            "arb_cancel_readback_passed": True,
            "arb_monthly_interval_months": 1, "arb_annual_interval_months": 12,
            "arb_annual_readback_passed": True, "arb_annual_cancel_readback_passed": True,
            "one_time_cleanup": cleanup, "one_time_cleanup_readback": readback,
            "unexpected": "synthetic-private-value",
        }
        if status == "missing":
            del payload["transaction_approved"]
        elif status == "wrong-type":
            payload["transaction_approved"] = "true"
        elif status == "false":
            payload["transaction_approved"] = False
        path.write_text(json.dumps(payload), encoding="utf-8")
        output.write_text("", encoding="utf-8")
        run = subprocess.run([sys.executable, "-B", "-c", source], cwd=folder,
                             env={**os.environ, "GITHUB_OUTPUT": str(output), "CWP_GATEWAY_RESULT": "success"},
                             capture_output=True, timeout=15)
        if expected is None:
            if run.returncode == 0 or output.read_bytes():
                raise AssertionError("Unexpected cleanup states and malformed status fields must fail closed")
            continue
        run.check_returncode()
        data = json.loads(base64.b64decode(output.read_text().strip().split("=", 1)[1], validate=True))
        if (data.get("passed") is not expected or data.get("one_time_void_confirmed") is not (readback == "voided")
                or data.get("one_time_cleanup_readback") != readback or "unexpected" in data):
            raise AssertionError("Sandbox evidence must distinguish a request from a verified void")
        path.write_text(json.dumps(data), encoding="utf-8")
        verdict = subprocess.run([sys.executable, "-B", "-c", gate], cwd=folder, capture_output=True, timeout=15)
        if (verdict.returncode == 0) is not expected:
            raise AssertionError("Workflow conclusion must agree with the retained cleanup evidence")

runtime = (ROOT / "tests" / "anet_sandbox_runtime.py").read_text(encoding="utf-8")
if "import requests" in runtime or "playwright" in runtime or "https://api.authorize.net" in runtime:
    raise AssertionError("Credential-bearing sandbox runtime lost its standard-library/test-endpoint boundary")
tokenizer = (ROOT / "tests" / "anet_sandbox_tokenize.py").read_text(encoding="utf-8")
if 'if "ANET_SANDBOX_TRANSACTION_KEY" in os.environ' not in tokenizer:
    raise AssertionError("Tokenization driver no longer refuses an injected transaction key")

print("Reviewed sandbox workflows isolate browser dependencies from the transaction-key runners: PASS")
