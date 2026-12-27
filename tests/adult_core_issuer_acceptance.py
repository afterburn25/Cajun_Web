"""Disposable cross-project acceptance. Never use an existing database or a live issuer."""
import argparse
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
from urllib.parse import urljoin
import zipfile

import requests
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
BASE = "http://127.0.0.1:8091/existing"
AC_VERSION = "adult-core-1.0.0-beta.13"
AC_SOURCE = "5dafcd18338834df111402b6d7475c6cb287b8f3"
AC_SHA = "4f9125748535985ddcb1ed12ee8f63bf1e83a4ed2dad7b2cc68f60a0c2b1598b"
PUBLIC_SHA = "8c901773f9d384d4077aaf4a3338b59c43aff1cb539b1f3a32967c5cf87d65db"
LEGACY_SHA = "13bcf66cf069896017a6168556eba5211ec5bf3b1bee2aa23d354b4e9be5b6cf"


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def run(args, env, cwd, data=None):
    completed = subprocess.run(args, cwd=cwd, env=env, input=data, capture_output=True, timeout=120)
    require(completed.returncode == 0, "Failed private fixture step: " + Path(args[0]).name
            + " (exit " + str(completed.returncode) + ")")
    return completed.stdout


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def unpack(archive, folder):
    with zipfile.ZipFile(archive) as z:
        for member in z.infolist():
            name = member.filename
            require(not name.startswith("/") and "\\" not in name and ":" not in name
                    and ".." not in name.split("/") and (member.external_attr >> 16) & 0o170000
                    in (0, 0o100000, 0o040000), "Unsafe archive member")
        z.extractall(folder)


def verify_release(draft, source, env):
    # The source tree and signing key are pinned independently of the supplied package.
    sha = run(["git", "rev-parse", "HEAD"], env, source).decode().strip()
    require(sha == AC_SOURCE and not run(["git", "status", "--porcelain"], env, source),
            "Expected a clean checkout of the reviewed Adult Core verifier")
    archive = draft / (AC_VERSION + ".zip")
    key = draft / (AC_VERSION + "-STAGING-PUBLIC-KEY.pem")
    require(not archive.is_symlink() and not key.is_symlink()
            and digest(archive) == AC_SHA and digest(key) == PUBLIC_SHA, "Wrong archive or staging key")
    files = [".zip", ".zip.sha256", ".manifest.json", ".manifest.sig",
             "-upgrade.zip", "-upgrade.zip.sha256", "-upgrade.manifest.json", "-upgrade.manifest.sig",
             ".release-matrix.json", "-STAGING-PUBLIC-KEY.pem", ".release-set.json", ".release-set.sig"]
    checked = json.loads(run(["php", "scripts/verify-signed-release-set.php",
                             *(str(draft / (AC_VERSION + ext)) for ext in files)], env, source))
    require(checked["source_commit"] == AC_SOURCE and checked["artifacts_authenticated"] is True
            and checked["documentation_authenticated"] is True and checked["gate_evidence_authenticated"] is True,
            "Signed release identity mismatch")
    return archive


@contextmanager
def service(args, env, cwd):
    process = subprocess.Popen(args, cwd=cwd, env=env, stdin=subprocess.DEVNULL,
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        yield process
    finally:
        if process.poll() is None:
            process.terminate()
            try:
                process.wait(timeout=10)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait(timeout=10)


def available_port(port=0):
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", port))
        return sock.getsockname()[1]


@contextmanager
def database(bin_dir, root, env):
    port = available_port()
    data = root / "database"
    password = secrets.token_hex(24)
    user_password = secrets.token_hex(24)
    windows = os.name == "nt"

    def exe(name):
        return str(bin_dir / (name + (".exe" if windows else "")))

    if windows:
        run([exe("mariadb-install-db"), "--datadir=" + str(data), "--password=" + password,
             "--port=" + str(port)], env, root)
    else:
        import pwd
        user = pwd.getpwuid(os.getuid()).pw_name
        require(os.getuid() != 0, "Run the isolated engine as an unprivileged user")
        run([exe("mariadb-install-db"), "--no-defaults", "--datadir=" + str(data),
             "--auth-root-authentication-method=socket", "--auth-root-socket-user=" + user],
            env, root)
    args = [exe("mariadbd"), "--no-defaults", "--datadir=" + str(data),
            "--bind-address=127.0.0.1", "--port=" + str(port), "--skip-log-bin",
            "--pid-file=" + str(root / "local.pid"), "--log-error=" + str(root / "database.log")]
    if windows:
        args.append("--basedir=" + str(bin_dir.parent))
        server = ["--protocol=tcp", "--host=127.0.0.1", "--port=" + str(port), "--user=root"]
        admin = dict(env, MYSQL_PWD=password)
    else:
        args.append("--socket=" + str(root / "local.sock"))
        server = ["--protocol=socket", "--socket=" + str(root / "local.sock"), "--user=" + user]
        admin = env
    client = [exe("mariadb"), "--no-defaults", *server, "--batch", "--skip-column-names"]
    with service(args, env, root) as process:
        for _ in range(100):
            require(process.poll() is None, "Disposable database stopped")
            probe = subprocess.run(client, input=b"SELECT @@datadir", env=admin, capture_output=True)
            if probe.returncode == 0:
                require(Path(probe.stdout.decode().strip()).resolve() == data.resolve(), "Wrong database")
                break
            time.sleep(.2)
        else:
            raise RuntimeError("Disposable database did not start")
        sql = "CREATE USER 'cwp_test'@'127.0.0.1' IDENTIFIED BY '" + user_password + "';"
        for name in ["cwp_test", *("ac_local_" + str(i) for i in range(6))]:
            sql += "CREATE DATABASE " + name + " CHARACTER SET utf8mb4;"
            sql += "GRANT ALL ON " + name + ".* TO 'cwp_test'@'127.0.0.1';"
        run(client, admin, root, sql.encode())
        yield dict(env, CWP_TEST_DATABASE="cwp_test", CWP_TEST_HOST="127.0.0.1",
                   CWP_TEST_PORT=str(port), CWP_TEST_USER="cwp_test", CWP_TEST_PASSWORD=user_password)

def stage_source(commit, package, work, env):
    # Use the release builder's regular-blob reader. Ignored files and local
    # symlinks cannot enter a fixture even if they are present under site/.
    sys.path.insert(0, str(ROOT / "tools"))
    from build import CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS, source_blobs

    names = run(["git", "ls-tree", "-r", "--name-only", commit], env, ROOT).decode().splitlines()
    shipping = {item[5:] for item in names if item.startswith("site/")} - CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS
    with source_blobs(commit, names) as blob, zipfile.ZipFile(package) as z:
        entries = z.namelist()
        require(len(entries) == len(set(entries)) and set(entries) == shipping,
                "Issuer package is not the exact shipping inventory")
        for name in entries:
            source = blob("site/" + name)
            require(z.read(name) == source, "Issuer source mismatch")
            dest = work / "site" / name
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(source)
        (work / "tests").mkdir()
        for name in ("native.php", "fixture_db.php"):
            (work / "tests" / name).write_bytes(blob("tests/" + name))
        legacy = "tests/fixtures/CajunWebPro-1.0.8-COMPLETE-UPLOAD.zip"
        (work / "legacy.zip").write_bytes(blob(legacy))


def prepare_site(work, env, package):
    legacy = work / "legacy.zip"
    require(digest(legacy) == LEGACY_SHA, "Incorrect retained fixture")
    runtime = work / "test-runtime"
    runtime.mkdir()
    unpack(legacy, runtime / "legacy")
    data = run(["php", "-r",
                "define('CWP_BOOT',true);require $argv[1];"
                "echo json_encode(['schema'=>schema_statements('ci_'),'settings'=>default_settings()],JSON_THROW_ON_ERROR);",
                str(runtime / "legacy/app/schema.php")], env, work)
    (runtime / "legacy-schema.json").write_bytes(data)
    run(["php", "tests/native.php"], env, work)
    site = runtime / "web/existing"
    unpack(package, site)
    shutil.copyfile(runtime / "config-fixture.php", site / "config.php")
    return site


def post(session, url, action, overrides):
    page = session.get(url, timeout=30, allow_redirects=False)
    require(page.status_code == 200 and page.url.startswith(BASE + "/"), "Owner page unavailable")
    form = BeautifulSoup(page.content, "html.parser").select_one(f'form:has(input[name=action][value="{action}"])')
    require(form is not None, "Missing installed action " + action)
    data = {node["name"]: node.get("value", "") for node in form.select("input[name]")
            if node.get("type") not in ("checkbox", "radio", "submit", "button", "file")}
    data.update(overrides)
    target = urljoin(url, form.get("action") or url)
    require(target.startswith(BASE + "/"), "Unexpected form target")
    response = session.post(target, data=data, timeout=30, allow_redirects=False)
    if response.status_code == 303:
        target = urljoin(target, response.headers["Location"])
        require(target.startswith(BASE + "/"), "Unexpected redirect")
        response = session.get(target, timeout=30, allow_redirects=False)
    require(response.status_code == 200, "Unexpected HTTP result for " + action)
    return response


def issue(work, env, archive, minutes):
    def db(sql, params=()):
        command = json.dumps({"sql": sql, "params": params}).encode()
        return json.loads(run(["php", "tests/fixture_db.php"], env, work, command))

    session = requests.Session()
    session.trust_env = False
    admin = BASE + "/admin/index.php?view="
    licenses, catalog = admin + "studio-licenses", admin + "catalog"
    password = "Synthetic owner passphrase 2026"
    page = post(session, admin + "login", "login", {"email": "owner@example.invalid", "password": password})
    require("Sales pipeline" in page.text, "Owner login failed")

    def settings(key):
        return db("SELECT value FROM ci_settings WHERE name=?", [key])

    for marker, url, action, fields in [
        ("staff_schema_version", admin + "staff", "staff_migrate", {"owner_id": "1", "confirm": "1"}),
        ("license_schema_version", licenses, "studio_license_setup", {}),
        ("catalog_schema_version", catalog, "catalog_migrate", {"confirm": "1"}),
        ("software_commerce_version", licenses, "software_commerce_setup", {}),
        ("software_product_model_version", catalog, "catalog_software_prepare",
         {"confirm": "1", "owner_password": password}),
    ]:
        if not settings(marker):
            post(session, url, action, fields)
        require(settings(marker), "Missing " + marker)
    # Keep this catalog private. Seed only the fixture relationships, never retail prices.
    target = work / 'test-runtime/private' / archive.name
    shutil.copyfile(archive, target)
    db("INSERT INTO ci_software_product_groups (group_key,name,description,created_by,updated_by,created_at,updated_at) VALUES ('ADULT-CORE','Adult Core','Disposable QA only',1,1,NOW(),NOW())")
    db("INSERT INTO ci_software_assets (sku,version,title,file_path,sha256,byte_size,is_published,released_at,created_at) VALUES ('SOFTWARE-PACKAGE-AAAAAAAAAAAAAAAAAAAAAAAA-FULL','1.0.0-beta.13','Adult Core',?,?,?,1,NOW(),NOW())",[archive.name,AC_SHA,archive.stat().st_size])
    db("INSERT INTO ci_software_product_packages (group_id,asset_id,package_kind,created_at) VALUES (1,1,'full',NOW())")
    db("INSERT INTO ci_software_product_releases (group_id,version,release_notes,installation_instructions,full_asset_id,status,created_by,updated_by,created_at,updated_at) VALUES (1,'1.0.0-beta.13','QA fixture','QA fixture',1,'published',1,1,NOW(),NOW())")
    products = []
    for i, edition in enumerate(['LITE', 'PRO'], 1):
        db("INSERT INTO ci_software_product_editions (group_id,edition_key,name,description,created_at,updated_at) VALUES (1,?,?,'Disposable QA only',NOW(),NOW())",[edition,edition.title()])
        db("INSERT INTO ci_software_edition_rules (edition_id,max_installations,max_activations,update_months,support_months,staging_domains,development_domains,updated_by,updated_at) VALUES (?,2,3,12,12,1,1,1,NOW())",[i])
        for term in ['once', 'month', 'year']:
            sku = 'SOFTWARE-ADULT-CORE-' + edition + ('' if term == 'once' else '-' + term.upper())
            products.append((sku, edition.lower(), term))
            db("INSERT INTO ci_catalog_products (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,'software','draft',?,'USD',NULL,0,NULL,'','QA only','','',0,1,NOW(),NOW())",[sku,'Adult Core '+edition.title(),term])
            db("INSERT INTO ci_software_product_policies (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) SELECT id,'adult-core','[]',12,2,1,1,NOW() FROM ci_catalog_products WHERE sku=?",[sku])
            db("INSERT INTO ci_software_product_offers (edition_id,product_id,billing_term,enabled,created_at,updated_at) SELECT ?,id,?,1,NOW(),NOW() FROM ci_catalog_products WHERE sku=?",[i,term,sku])
    require(len(db("SELECT id FROM ci_software_product_offers")) == 6
            and len(db("SELECT id FROM ci_software_product_releases")) == 1,
            "Expected six offers on one shared release")
    # Allow six real rate-limit windows before the paid-through deadline.
    deadline = (int(time.time()) // 60 + minutes) * 60
    expires = time.strftime("%Y-%m-%dT%H:%M", time.gmtime(deadline))
    grants = []
    for idx, (sku, edition, term) in enumerate(products):
        domain = f"ac{idx}.example"
        review = post(session, licenses, "software_license_review", {
            "product_id": sku, "customer_id": "1",
            "license_type": "standard" if term == "once" else "temporary",
            "licensee_name": "Disposable QA", "domain": domain,
            "expires_at": "" if term == "once" else expires,
        })
        issued = post(session, review.url, "software_license_issue", {"confirm": "1"})
        item = BeautifulSoup(issued.content, "html.parser").select_one("#created-license-key")
        require(item is not None and item.get("value"), "One-time confirmation is missing")
        key = item["value"]
        reloaded = session.get(licenses, timeout=30, allow_redirects=False)
        require(reloaded.status_code == 200 and "Issue a customer license" in reloaded.text
                and key not in reloaded.text and 'id="license-created"' not in reloaded.text,
                "Key confirmation must be one-time")
        require(db("SELECT COUNT(*) AS n FROM ci_website_licenses WHERE product_id=?", [sku]) == [{"n": 1}],
                "Expected one license per SKU")
        grants.append({"sku": sku, "edition": edition, "term": term, "domain": domain, "key": key})
    require(db("SELECT COUNT(*) AS n FROM ci_software_subscriptions") == [{"n": 0}]
            and db("SELECT COUNT(*) AS n FROM ci_software_entitlements WHERE license_type='temporary' "
                   "AND expires_at IS NOT NULL") == [{"n": 4}], "Expected finite, non-renewing grants")
    session.close()
    require(len({item["key"] for item in grants}) == 6, "Manual keys must be distinct")
    check_manual_state(work, env, grants, deadline)
    return grants, deadline


def check_manual_state(work, env, grants, deadline):
    def rows(sql):
        payload = json.dumps({"sql": sql, "params": []}).encode()
        return json.loads(run(["php", "tests/fixture_db.php"], env, work, payload))

    expected = sorted((g["sku"], "standard" if g["term"] == "once" else "temporary",
                       None if g["term"] == "once" else time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(deadline)))
                      for g in grants)
    state = rows("SELECT l.product_id,e.license_type,e.expires_at FROM ci_website_licenses l "
                 "JOIN ci_software_entitlements e ON e.license_id=l.id "
                 "WHERE l.is_active=1 AND l.is_master=0 AND e.invoice_id IS NULL AND e.unit_number IS NULL")
    actual = sorted((r["product_id"], r["license_type"], r["expires_at"]) for r in state)
    require(len(expected) == 6 and expected == actual, "Unexpected manual grant type, linkage or UTC deadline")
    for table in ("orders", "charges", "charge_attempts", "subscriptions", "subscription_receipts"):
        require(rows("SELECT COUNT(*) AS n FROM ci_software_" + table) == [{"n": 0}],
                "Unexpected billing record for manual grants")


def verify_manual_expiry(work, env, grants, deadline):
    # Wait for wall-clock expiry, leaving the grants, server clock and rate limits intact.
    remaining = deadline - time.time()
    require(0 < remaining <= 1800, "Missing pre-expiry observation window")
    time.sleep(max(61, remaining + 2))
    require(time.time() > deadline, "Clock did not pass the paid-through deadline")
    with requests.Session() as session:
        session.trust_env = False
        for grant in grants:
            payload = {"license_key": grant["key"], "product_id": grant["sku"], "domain": grant["domain"]}
            result = session.post(BASE + "/api/validate.php", json=payload, allow_redirects=False, timeout=20)
            require(result.status_code == 200, "Inconclusive post-expiry response")
            verdict = result.json()
            active = grant["term"] == "once"
            require(verdict.get("authorized") is active and
                    verdict.get("error") == (None if active else
                        "License expired, over its installation limit, or not authorized"),
                    "Unexpected paid-through verdict")
    check_manual_state(work, env, grants, deadline)
    print(json.dumps({"expired_denials": 4, "perpetual_authorizations": 2,
                      "manual_billing_records": 0}), flush=True)


def prepare_storage(root):
    # Only the disposable extraction may be prepared. Never change an existing
    # directory, follow a symlink or modify a signed archive.
    storage = root / "storage"
    storage.mkdir(mode=0o700, exist_ok=False)
    info = storage.lstat()
    require(storage.is_dir() and not storage.is_symlink() and info.st_uid == os.geteuid()
            and info.st_mode & 0o7777 == 0o700, "Unsafe disposable private storage")


def observe(work, env, archive, grants, prepare):
    results = []
    for index, grant in enumerate(grants):
        if index:
            # Six product lookups plus a wrong-domain probe must fit the real ten-per-minute limit.
            time.sleep(61)
        root = work / f"site-{index}"
        unpack(archive, root)
        if prepare:
            prepare_storage(root)
        record = dict(grant, root=root.as_posix(), db=f"ac_local_{index}")
        proof = json.loads(run(["php", str(ROOT / "tests/adult_core_issuer_probe.php")],
                               env, work, json.dumps(record).encode()))
        require(proof["identical"] is True and proof["denials"] == 6, "Wrong license verdict")
        result = {k: grant[k] for k in ("sku", "edition", "term")}
        result.update(proof)
        print(json.dumps(result), flush=True)
        results.append(result)
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--adult-source", type=Path, required=True)
    parser.add_argument("--draft", type=Path, required=True)
    parser.add_argument("--mariadb-bin", type=Path, required=True)
    parser.add_argument("--cwp-package", type=Path, required=True)
    parser.add_argument("--issuer-commit", required=True)
    parser.add_argument("--issuer-package-sha256", required=True)
    parser.add_argument("--prepare-storage", action="store_true",
                        help="Separate Linux operator test with a new private storage directory per extraction")
    parser.add_argument("--expiry-minutes", type=int, default=10,
                        help="UTC paid-through window for disposable grants (10 to 30 minutes)")
    args = parser.parse_args()
    require(10 <= args.expiry_minutes <= 30, "Invalid expiry window")
    require(not args.prepare_storage or (os.name == "posix" and os.geteuid() != 0),
            "Storage preparation requires an unprivileged POSIX user")
    print(json.dumps({"operator_prepared_storage": args.prepare_storage,
                      "expiry_minutes": args.expiry_minutes}), flush=True)
    env = {key: os.environ[key] for key in ("PATH", "SystemRoot", "TEMP", "TMP", "PHPRC", "LANG")
           if key in os.environ}
    source = args.adult_source.resolve()
    archive = verify_release(args.draft.resolve(), source, env)
    package = args.cwp_package.resolve()
    require(digest(package) == args.issuer_package_sha256, "Issuer package hash mismatch")
    require(len(args.issuer_commit) == 40 and all(c in "0123456789abcdef" for c in args.issuer_commit),
            "Supply the exact CWP revision")
    require(not run(["git", "status", "--porcelain", "--untracked-files=all", "--", "site", "tests/native.php",
                     "tests/fixture_db.php", "tests/fixtures"], env, ROOT), "Uncommitted issuer source")
    require(not run(["git", "diff", "--name-only", args.issuer_commit, "--", "site", "tests/native.php",
                    "tests/fixture_db.php", "tests/fixtures"], env, ROOT), "Issuer source differs from tested revision")
    require(not run(["git", "diff", "--name-only", args.issuer_commit, "--", "tools/build.py",
                    "tools/release_semver.py"], env, ROOT), "Package rules differ from tested revision")
    available_port(8091)
    available_port(8787)
    with tempfile.TemporaryDirectory(prefix="cwp-issuer-") as directory:
        work = Path(directory)
        stage_source(args.issuer_commit, package, work, env)
        with database(args.mariadb_bin.resolve(), work, env) as fixture_env:
            site = prepare_site(work, fixture_env, package)
            fixture_env["CWP_LOCAL_ISSUER_PROOF"] = "1"
            fixture_env["AFTERBURN_PRO_AGENT_TOKEN"] = secrets.token_urlsafe(42)
            agent = [sys.executable, str(source / "scripts/pro-agent-demo.py")]
            php = ["php", "-S", "127.0.0.1:8091", "-t", str(site.parent)]
            with service(agent, fixture_env, work) as demo, service(php, fixture_env, work) as server:
                for _ in range(100):
                    require(demo.poll() is None and server.poll() is None, "Disposable service terminated")
                    try:
                        with socket.create_connection(("127.0.0.1", 8091), timeout=.3):
                            break
                    except OSError:
                        time.sleep(.2)
                else:
                    raise RuntimeError("Issuer failed to start")
                grants, deadline = issue(work, fixture_env, archive, args.expiry_minutes)
                results = observe(work, fixture_env, archive, grants, args.prepare_storage)
                verify_manual_expiry(work, fixture_env, grants, deadline)
    print(json.dumps({"source": args.issuer_commit, "package_sha256": digest(package),
                      "adult_source": AC_SOURCE, "adult_sha256": AC_SHA, "grants": len(results),
                      "denials": sum(x["denials"] for x in results), "installations": sum(
                          x["installer"] == "installed" for x in results)}))
    require(all(item["installer"] == "installed" for item in results), "Installer acceptance incomplete")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        # Do not print response bodies, secrets, keys, private paths or exception traces.
        print("Issuer diagnostic stopped:", type(error).__name__,
              str(error) if type(error) is RuntimeError else "", file=sys.stderr)
        raise SystemExit(1) from None
