"""Current test target is the source version; historical fixtures remain explicit."""
from pathlib import Path
import importlib.util,re
ROOT=Path(__file__).resolve().parents[1]
_SPEC=importlib.util.spec_from_file_location('cwp_release_semver',ROOT/'tools/release_semver.py')
_SEMVER=importlib.util.module_from_spec(_SPEC);_SPEC.loader.exec_module(_SEMVER)
valid_release_version=_SEMVER.valid_release_version
require_release_version=_SEMVER.require_release_version
release_core=_SEMVER.release_core
VERSION=require_release_version(re.search(r"const CWP_VERSION = '([^']+)'",(ROOT/'site/config/defaults.php').read_text(encoding='utf-8')).group(1))
STAGE='cwp-update-'+VERSION
RECOVERY='structure-'+VERSION
LOCK_RECOVERY='structure-1.11.0'  # Original retained inode shared by every supported updater.
