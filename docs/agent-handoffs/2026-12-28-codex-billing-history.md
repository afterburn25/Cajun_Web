# Customer software billing history | #399

Software & Licenses now lists 25 orders at a time. Use Recurring orders to find subscription controls without paging through one-time purchases. Within a recurring order use Older renewals, Newer renewals and Latest renewals to browse groups of twelve invoices. Payment and cancellation permissions remain with the primary account. History links only read data. The owner and project ownership checks remain in both queries.

No migration, new gateway request or external account is needed. Pagination uses the database row identity and preserves the support context. If history changes while browsing, Latest orders returns to the most recent entries.

Run the isolated product model browser suite with the COMPLETE-UPLOAD build. It exercises 101 later purchases, 38 accessible renewal entries and a deliberately mislinked receipt whose invoice belongs to another client. The test checks cancellation availability without submitting it, rejects malformed positions and compares the original subscriptions and receipts after browsing.
