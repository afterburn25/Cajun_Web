# Pending site billing | #399

A recurring edition switch now carries a sorted set of per-product-group site digests as part of the retained quote. While payment is pending, under review or paid awaiting application, a new order, an earlier unpaid invoice or a second license cannot start another recurring schedule for those sites. This includes the interval before any gateway subscription exists. The reserving switch must still pass its own current source, delivery, terms and owner checks.

A changed registration does not move an existing hold. Review the original customer, quote, retained attempt and merchant evidence before continuing. Do not delete history or authorize a second charge to clear the warning. Older recurring holds with a mapped edition and no site evidence conservatively pause that group for the customer. Older unreserved edition quotes need a new review. Existing standalone quotes keep their original representation.

Use the isolated product model browser workflow to test a reserved change, active subscription and unrelated eligible invoice together. The fixture uses no live gateway or provisioning. This does not perform automatic cutover or establish merchant acceptance.
