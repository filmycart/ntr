# Sandbox acceptance checklist

- Import schema into a compatible development database; verify 51 tables and seeded permissions. Confirm product catalog still works.
- Bootstrap a verified admin account. Test unauthenticated access (401), unauthorized module (403), view-only roles, super-admin restrictions, and rejected missing/incorrect CSRF (403).
- Create, view, update and delete disposable master records; test mandatory fields, malformed inputs, invalid foreign IDs, duplicates (409), and FK-restricted deletes (409).
- Adjust stock up/down on an existing variant. Compare stock_before, stock_after, signed delta and activity log; try decrement below zero. Test simultaneous adjustments and rollback on failure.
- Seed an order through your checkout service. Verify permitted forward transition, order history and audit; test invalid skips and cancellation rejection.
- Verify payment/refund, purchase order and log mutations are rejected. Verify cart session identifiers never appear in response or page.
- Check moderation changes only status. Test nested CMS menu constraints and invalid URLs. Check all sidebar links, modal view/create/edit and DataTables search/export.
- Test malicious HTML inputs are escaped in admin screens; validate storefront sanitization separately. Verify CSV formula-like strings are neutralized.
- Review query logs, access privileges, session security, error handling and performance before release.
