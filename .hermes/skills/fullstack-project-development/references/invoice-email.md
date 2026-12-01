# Invoice emailing — Gmail HTML+CSS-inline + separate DOMPDF PDF

Recipe for emitting an invoice two ways: a downloadable PDF (DomPDF) and an
HTML+CSS-inline version for Gmail delivery.

## Why two outputs? (decision)
- **PDF** — user downloads/attaches; rendered from `resources/views/invoice.blade.php` via `Barryvdh\DomPDF`. Readable in any desktop viewer.
- **Gmail** — Gmail strips `<style>` blocks and external CSS, and renders webkit. The only reliable channel is **inline `style=""` attributes on every element**, table-layout for structure, and no external resources.

## File layout
```
backend/resources/views/
  invoice.blade.php                 <- PDF layout (no inline style=""; clean structure)
  emails/
    invoice.blade.php               <- HTML+CSS-inline layout for Gmail
backend/app/Services/
  InvoiceEmailService.php           <- render() -> HTML string (uses View::make(...)->render())
backend/app/Mail/
  InvoiceMail.php                   <- Mailable; sets subject + body to the inline HTML
backend/app/Http/Controllers/Api/*.php
  (MedicalRecordController / PrescriptionController) -> Mail::send(new InvoiceMail($payment))
```

## Flow
1. A payment is created (via `BillingService` or already existing) for a visited patient with insurance `umum`.
2. `InvoiceService::generateForPayment()` renders the PDF (`Pdf::loadView('invoice', [...])`) and writes to `storage/app/public/invoices/<invoice_number>.pdf`.
3. `InvoiceEmailService::html($payment)` renders the inline-HTML Blade (`emails.invoice`) and returns the string.
4. `Mail::send(new InvoiceMail($payment))` dispatches it. `$payment` is type-hinted so the Mailable resolves `visit` and `bill` from the DB within the transaction boundary (Eloquent lazy-loads only the relations already loaded on the payment/visit).

## Gmail + inline CSS rules (the non-negotiables)
- **Table layout only.** Nest `<table>` rows for fields and `border-collapse:collapse` for the item table.
- **Inline every element.** Every tag reachable in Gmail gets an inline `style=""`. Never rely on a `<style>` block.
- **No external resources.** No `<link>`, no `<script>`, no `url()` to a remote image. Use `data:image` only if you must; otherwise inline the text.
- **`width` + `border-collapse`.** Set explicit `width` on tables and `1px solid #ddd` borders; avoid `max-width` on containers.
- **Avoid modern layout CSS.** No `display:flex`, `display:grid`, `position:fixed`, or `::before/::after` content — Gmail's webkit drops or mangles them.
- **Heading / typography.** Use `font-size`/`font-weight` on each element; do not rely on inherited type scale.
- **Colors.** Inline `#rrggbb` (or named) on each element; no `hsl()`, `rgba()` needing a parent, no CSS variables.
- **Fonts.** `font-family` is inherited — set it once on `<body>` and it cascades, but keep `Arial, Verdana, sans-serif` as the fallback chain.
- **Length.** Keep the email body under ~640px wide; Gmail is a narrow viewport on mobile.

## Keeping PDF and email in sync
Both render from the same `$payment`, `$visit`, and `$bill` keys, so layout changes
only need one place to regenerate. The PDF view is plain and readable in a viewer;
the email view is restricted to Gmail-safe constructs and is intentionally more compact.

## Verification
- `php -l` every new PHP file (service, Mailable, controllers).
- For one seeded payment: `php artisan tinker` → `$m = Mail::to('x@y.z')->raw(InvoiceEmailService::html($payment));` (or use `Mail::to(...)->send(new InvoiceMail($payment))` and read `storage/logs/laravel.log` for the queued message body).
- Confirm the PDF still writes to `storage/app/public/invoices/` (`.svelte-kit/output` / `vendor` paths untouched).
