# BillKendra — OSPOS foundation

This migration branch starts from the official Open Source Point of Sale (OSPOS) 3.4.3 release as the billing/inventory foundation.

- Upstream: https://github.com/opensourcepos/opensourcepos
- Release: 3.4.3 (stable release)
- Original MIT `LICENSE`, copyright notices, and mandatory visible OSPOS footer signature are retained. Do not remove or alter those notices.
- This branch is an isolated migration workspace. The existing BillKendra application remains on `main` and has not been overwritten.

## Hosting prerequisites

Use a PHP release supported by OSPOS 3.4.3, required PHP extensions, and MySQL/MariaDB versions listed in `docs/INSTALL.md`. Configure the allowed hostname and database credentials in a private `.env` file; never commit real credentials. The web server must serve the `public/` directory.

## Next BillKendra work

Adapt branding around the required upstream attribution, then implement tenant/company onboarding, plans, GST defaults, purchase import, stock and invoice workflows. Do not connect the old BillKendra database until a reviewed migration is prepared and backed up.
