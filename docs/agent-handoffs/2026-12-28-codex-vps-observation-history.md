# HC-10 | Comparing saved VPS inventories

In 20i settings open Cloud and VPS inventory. The comparison appears after two saved observations of the same list on the same account revision and credential. Regular and managed lists are independent. A different connection revision or credential starts a new comparison baseline. A failed refresh preserves the last two saved observations and leaves the historical warning visible.

The owner sees the earlier UTC time, skipped entries, IDs in both lists and IDs present in only one. Partial lists may omit valid IDs. Coverage is unknown even when every returned entry validates. Check the provider account before acting. The comparison cannot confirm a creation, deletion, reassignment, available quota or customer ownership.

The reader uses the original storage, proofs and owner authorization. It makes no new network request. An invalid earlier observation blocks the comparison instead of being skipped. Restore the matching database and private storage together if verification fails. No new schema or migration.

Use the disposable Linux MySQL and MariaDB native tests and the matching packaged browser tests. They use synthetic fixed GET responses. External acceptance still needs owner-authorized staging access, a dedicated 20i account with known inventory and comparison with the reseller dashboard. No live access or customer action is authorized by this change.
