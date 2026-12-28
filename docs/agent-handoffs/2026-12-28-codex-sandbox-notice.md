# Application 52245058607 | Sandbox inbox

The native/browser job stopped at the owner notification page after the 1.6 upgrade
and before the receiver exercises. The held view retained the live billing warning
but no longer stated the client checkout restriction. A new rendered-view assertion
reproduced the omission. Restore the scope at the receiver without changing the
action handler, payment settings, gateway, or original HTTP and Chromium checks.

Run tests/admin_payment_notifications_view_contract.php with normal and minimal PHP.
Verify on a fresh disposable installed site and retain the full Application gate
for the combined candidate. A view check alone does not establish receiver delivery.
