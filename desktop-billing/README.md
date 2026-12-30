# BillKendra Desktop

A Windows-first, offline-first billing and inventory desktop application built with C# WinForms and .NET 10.

## Current starter milestone
- Windows Forms shell with Dashboard, Products, Sales, Purchases, Customers, Suppliers, Reports and Settings navigation.
- Local SQLite database created automatically in the user's Local Application Data folder.
- Product master: add, list and search products with SKU, barcode, unit, purchase price, sale price, MRP, GST rate and opening stock.
- Database schema includes a local sync outbox to queue changes while offline.

## Build
1. Install the .NET 10 SDK and Visual Studio 2026 (or newer Visual Studio with .NET desktop development workload).
2. Open `BillKendra.Desktop.csproj`.
3. Restore NuGet packages and run.

CLI:
```powershell
dotnet restore
dotnet run
```

## Offline + online sync design
The desktop app writes business data to SQLite first. Mutations are also recorded in `sync_outbox`. A future sync worker will send queued records to an authenticated HTTPS API and mark them synced only after server acknowledgement. The server must enforce tenant/business/branch isolation and idempotency; clients must never connect directly to the production MySQL database.

## Planned next milestones
1. Sales POS, invoice numbering and PDF/thermal printing.
2. Purchase invoices and purchase returns.
3. Customer/supplier ledgers, payments and reports.
4. Authenticated API, device registration, conflict handling and background sync.
5. Installer, auto-update and backup/restore.

> This is the first source-code milestone, not a finished production billing system. Online sync is designed but not yet connected to a server.
