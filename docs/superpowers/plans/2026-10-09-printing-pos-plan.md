# Printing & POS Settings — Thermal Receipt, Invoice PDF (DomPDF) Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax. "P-days" are printing working days, each tied to a Day (`D<n>`) of `2026-10-09-erp-v3-day-by-day.md`.

**Goal:** One configurable printing system: 80 mm / 58 mm thermal receipts, A4 invoices & quotations (DomPDF), packing slips and labels — all driven by **Print Settings** (printers, templates, receipt options, POS behaviour), reliable job queue with reprint, Bangla-correct output, and POS auto-print + cash-drawer.

**Architecture:** Replace the hard-coded `config/printing.php` with DB-backed settings (`printers`, `print_profiles`, `print_templates`) managed in *Settings → Printing*. A `PrintManager` picks (printer, engine, template) per document type and store, produces output through one of three **engines**, and records every attempt in `print_jobs`. Existing flows (`DirectPrintService`, QZ Tray, `InvoicePrintPdfService`, `print_jobs`) are wrapped, not thrown away.

**Tech Stack:** Laravel, `barryvdh/laravel-dompdf` (installed), existing `DirectPrintService` (SumatraPDF / PowerShell / `lp`), QZ Tray (`qz/`, `resources/js/lib/qz`), Vue 3, `mike42/escpos-php` (new, ESC/POS byte builder), optional `spatie/browsershot` (headless Chromium) for Bangla PDFs.

**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` §6, §10 · **Backend:** `2026-10-09-backend-architecture.md` §8 · **Web UI:** `2026-10-09-ui-design-system.md`

## What exists today (from the repo)

| Piece | State |
|---|---|
| `config/printing.php` | single printer name `Xprinter XP-T361U` (env), SumatraPDF path, `lp` command; paper sizes in DomPDF points: packaging slip 2.98×3.98 in, logo 2×2.99 in, **receipt 80 mm × 200 mm fixed** |
| `InvoicePrintPdfService` | DomPDF builders: `packagingSlip`, `packagingSlipBulk`, `combined` (logo page + receipt), `instruction`, `logo`; items come from `ParseInstructionService` (free text) |
| Views | `resources/views/prints/{invoices,pdf}/*.blade.php` (receipt, labels, slips, barcode labels) |
| `DirectPrintService` | prints a PDF on the **server's** printer (Windows: SumatraPDF → PowerShell fallback; Linux: `lp`) |
| `print_jobs` + `PrintJob` | queue table (status, printer_name, pdf_path, error, timestamps); routes: direct-print, queue, bulk, retry |
| QZ Tray | browser-side printing from the cashier PC (`QzPrinterPanel.vue`, `lib/qz`, saved printer in local storage) |
| Fonts | `defaultFont: DejaVu Sans` — **no Bangla glyph shaping in DomPDF** |

### Problems this plan fixes
1. Receipt page height is fixed at 200 mm → long invoices split across pages / waste paper.
2. Printer, paper and receipt layout are hard-coded; no UI, no per-store setting, no test print.
3. Items are parsed from text (until sale `invoice_items` exist, D43–46).
4. **DomPDF cannot shape Bangla** (conjuncts render broken) — the plan must route Bangla output to a shaping-capable engine.
5. No cash drawer, no copies, no auto-print on sale, no reprint audit, no mobile printing.

## Global Constraints

- Existing buttons/routes (`invoices.direct-print`, `print-jobs.*`, QZ panel) keep working until P-day 9; they call `PrintManager` internally from P-day 4.
- A print failure must never block or roll back a sale; it creates a failed `print_job` with a Retry action.
- Receipts must print correctly for: English, Bangla, mixed names, long product names (wrap), 1–60 lines, tax/discount/loyalty lines, ৳ symbol.
- Paper width is a setting (58/80 mm, printable area configurable, default 72 mm of 80); height is dynamic for thermal.
- Printer settings are per **store** (default store now; schema ready for multiple) with a global fallback.
- Documents are rendered from snapshot data (`invoice_items` price/tax/discount at sale time), never from live product data.
- Settings changes are audited (`audit_logs`); permission `settings.printing` required.

## Review Focus

- Bangla text through DomPDF (broken conjuncts) — must have a verified engine path and a visual regression sample (golden PDF/PNG).
- Very long receipt (60+ lines) and very long single product name — no clipped text, correct cut position.
- Printer offline / driver renamed / SumatraPDF missing — job fails clearly, retry works, sale unaffected.
- Duplicate printing on double click or retry (idempotent per `(document, type, copy)` unless "Reprint" is explicit and logged).
- Cash drawer kick fires only for cash payments (and on explicit "Open drawer"), never on reprints.
- QZ certificate / silent printing prompts on the cashier PC; browser blocking pop-ups for PDF preview.
- Receipt shows loyalty points / due balance only after server totals (not client preview).

---

## 1. Print architecture

```
Document (sale, quotation, purchase, packing slip, label, statement)
   │  render(data snapshot)
   ▼
PrintManager::print(DocType, $model, PrintOptions)
   │  resolve → PrintProfile(store, doc type) → Printer + Template + Engine
   ▼
Engine ──► DomPDF (PDF)         A4 invoice, quotation, statements, packing slip, labels
       ├─► EscPos (raw bytes)    thermal receipt: fast, cutter, drawer, English (+ Bangla as raster image)
       └─► BrowserPdf/Pixel      Bangla-correct output: Chromium (Browsershot) PDF, or QZ HTML-pixel print
   ▼
Transport ──► server_queue (Sumatra/lp)  |  qz (browser→printer)  |  download/preview  |  (mobile: server_queue)
   ▼
print_jobs (status: queued → printing → printed | failed, attempts, error, payload ref)
```

**Engine choice (default, overridable per template):**
| Document | Latin-only | Contains Bangla |
|---|---|---|
| Thermal receipt 80/58 mm | **ESC/POS raw** (text mode, fastest, drawer + cut) | ESC/POS **raster** of a Chromium-rendered receipt image (shapes Bangla correctly) via Browsershot → PNG → `GS v 0` |
| A4 invoice / quotation / statements | DomPDF | Browsershot PDF (DomPDF fallback with warning) |
| Packing slip / labels / barcode labels | DomPDF | DomPDF (names rarely Bangla; if needed Browsershot) |
Decision gate in P-day 2: run the Bangla sample through DomPDF, Browsershot and ESC/POS raster on the real Xprinter and pick defaults from the printed results.

## 2. Data model (additive)

```
printers            id, store_id?, name, code, type(thermal80|thermal58|a4|label),
                    transport(server_queue|qz|browser), system_name (OS printer name),
                    paper_width_mm, printable_width_mm, dpi(203), chars_per_line(48|32),
                    supports_cut(bool), supports_drawer(bool), drawer_pin(0|1), codepage, is_default, active
print_profiles      id, store_id?, doc_type(receipt|invoice|quotation|packing_slip|label|purchase|statement),
                    printer_id, template_id, engine(auto|escpos|dompdf|browser), copies, auto_print(bool),
                    paper(JSON override), options(JSON)
print_templates     id, doc_type, name, engine, view (blade) OR layout(JSON for escpos), version, is_system, settings(JSON)
print_settings      (key/value in business_settings 'printing'): receipt options (below), POS behaviour
print_jobs          (existing) + printer_id, doc_type, documentable_type/id, engine, copies, attempts, payload_path,
                    requested_by, reprint_of_id, meta(JSON)
```
Seed from `config/printing.php`: printer "Xprinter XP-T361U" (thermal80, server_queue, 203 dpi, cut), profiles for receipt/packing_slip/label with current paper sizes. `config/printing.php` stays as fallback defaults only.

**Receipt options (stored in `print_settings`):** store name/logo/address/phone/BIN-VAT no., header & footer lines (en/bn), show: invoice no + barcode/QR of invoice no, date/time, cashier, customer name/phone, item SKU, per-line discount, tax breakdown, payment methods & change, due balance, loyalty earned/balance, courier + tracking, "Thank you" text, return policy text, rounding mode, font size (normal/large), language (`auto` = customer language, `bn`, `en`), paper-save (compact lines), number of copies, auto-cut, open drawer on cash sale.

## 3. Settings UI (Settings → Printing & POS)

Tabs:
1. **Printers** — list/add/edit; "Detect from QZ" (lists OS printers) and "Detect from server" (Windows `Get-Printer` / `lpstat -p`); paper & width; test buttons: *Print test page*, *Open drawer*, *Print Bangla sample*, *Print barcode sample*.
2. **Documents** — per doc type: printer, template, engine, copies, auto-print; live **preview** (PDF/PNG) with sample or a chosen real invoice.
3. **Receipt layout** — the options above with live 80 mm preview, light/dark UI, drag-to-reorder sections (items → totals → payments → footer) stored in template layout JSON.
4. **POS behaviour** — auto-print receipt on sale complete (cash/any), auto-open drawer on cash, print on hold? (no), print packing slip when shipped, ask-before-print toggle, default copies, reprint requires reason (permission `print.reprint`).
5. **Job history** — print jobs with status, retry, reprint, error text.
All strings en/bn; permissions `settings.printing`, `print.reprint`.

## 4. Thermal receipt design (80 mm, 203 dpi ≈ 576 dots; 72 mm printable ≈ 48 chars)

Sections (top→bottom, each toggleable): logo (raster, 1-bit dithered) · store block · title ("Invoice"/"Receipt") + invoice no (+Code128 barcode) · date/cashier/customer · items (name wraps to width; second line `qty × unit = total`; discount/tax small line) · subtotal / discount / tax / delivery / **grand total** (double height) · payments & change/due · loyalty · footer + QR (optional: invoice tracking URL) · feed + cut.
- ESC/POS builder `ReceiptEscPos` using `mike42/escpos-php`; width from printer settings; column layout helper for money alignment; 58 mm variant (32 chars).
- Bangla: render the same layout as HTML (`prints/receipt/receipt.blade.php`, Noto Sans Bengali, 576 px wide) → Browsershot screenshot → monochrome threshold → ESC/POS raster; cache by content hash to speed reprints.
- Dynamic height: ESC/POS is continuous (no height problem). For DomPDF/Browsershot receipt PDFs: two-pass render (first pass measures content height via a tall page and last element offset; second pass sets exact `[0,0,226.77,height]`), minimum 100 mm.

## 5. A4 invoice / quotation / statements (DomPDF)

- Blade templates `prints/documents/{invoice,quotation,purchase,credit-note,statement}.blade.php` sharing partials (header, party block, lines table, totals, bank/payment info, terms, footer); settings: logo, colours (tokens), paper A4/A5, orientation, columns shown (SKU, discount, tax), watermark (DRAFT/PAID/CANCELLED), signature line, terms text (en/bn).
- Options: `setPaper('a4')`, `dpi 150`, `isHtml5ParserEnabled`, `isRemoteEnabled=false` (images as data-URI via existing `imgToDataUri`), fonts registered via `dompdf` font cache: Inter (Latin) + DejaVu fallback; **Bangla documents go through Browsershot** (same Blade view, `@media print`, Noto Sans Bengali) — the template is shared; only the renderer differs (`PdfRenderer` interface: `DompdfRenderer`, `ChromiumRenderer`).
- Output: stream preview, download, email/WhatsApp attachment (store file under `storage/app/documents/<yyyy>/<mm>/`), consistent file names `INV-<no>.pdf`.
- Performance: queue bulk PDF (zip) jobs; cache static assets; limit 200 docs per bulk.
- Existing `InvoicePrintPdfService` becomes a thin facade calling `PdfRenderer` + templates, so packaging-slip/logo/barcode labels keep their sizes (from print profiles).

## 6. Job queue & transports

- `PrintManager::print()` always creates a `print_job` (idempotency key = doc + type + printer + copy index; explicit reprint creates `reprint_of_id`).
- **server_queue:** `PrintJob` → queued job `ProcessPrintJob` → `DirectPrintService` (PDF via Sumatra/PowerShell/`lp`) or **raw bytes** via new `RawPrintService` (Windows: `copy /b file \\localhost\<share>` or PowerShell `RawPrinterHelper`; Linux: `lp -o raw`); status updates, 3 attempts with backoff, error captured.
- **qz:** server returns a signed payload/bytes; browser (`lib/qz`) prints to the selected printer using the saved mapping (printer code ↔ QZ name); result reported back to `POST /print-jobs/{id}/result`.
- **browser:** open PDF preview/print dialog (fallback).
- Printer health: heartbeat (`Get-Printer`/`lpstat`) every 5 min → dashboard badge "Printer offline".
- Mobile: staff app triggers server_queue prints (`POST /api/mobile/print` with doc + printer); optional later: Bluetooth ESC/POS from the app using the same byte builder output endpoint (`GET …/receipt.bin`).

## 7. POS integration

- Sale complete (D80 POS, and normal sale form "Save & Print") → `PrintManager::print(receipt)` after commit via event `SaleCompleted`; payment method cash + printer supports drawer → ESC/POS drawer pulse (`ESC p 0 25 250`).
- Hold/resume doesn't print; return/refund prints a **credit note receipt**; shipment booked → packing slip auto-print setting; end-of-day register close → Z-report (sales by payment method, counts, opening/closing cash) on thermal.
- Buttons on invoice Action dropdown: Print receipt · Print A4 · Packing slip · Labels · Reprint (reason) — all through one `PrintMenu.vue` component.

## 8. Testing

- Unit: `ReceiptEscPos` golden-byte tests (fixtures for 58/80 mm, long names, 60 lines, discount/tax, loyalty), column wrapping, money alignment, drawer/cut commands.
- Feature: `PrintManager` resolves profile → printer/template/engine; fails over to default; failed transport → failed job, sale intact; idempotency; permission checks; settings validation.
- Render: golden PNGs for receipt (en/bn) and A4 invoice (en/bn) compared with tolerance; DomPDF Latin invoice parses as PDF (page count/size asserts); Browsershot test runs only if Chromium present (skipped otherwise with note).
- Manual (checklist in repo): print on the real Xprinter 80 mm: English, Bangla, 60-line, barcode scannable by `BarcodeScanner`, cut position, drawer kick, offline printer, QZ path, mobile-triggered print.

## 9. P-day plan

| P-day | Depends on | Work | Check |
|---|---|---|---|
| P1 | D7 | Migrations: `printers, print_profiles, print_templates`, extend `print_jobs`; models; seed from `config/printing.php`; `PrintSettings` accessor with config fallback | Existing print buttons unchanged; seeds create default printer + profiles |
| P2 | — | **Bangla spike**: print the same Bangla sample via DomPDF, Browsershot PNG→ESC/POS raster, QZ HTML-pixel on the real printer; record results in `docs/plans/printing-bangla-spike.md`; choose defaults | Decision recorded with photos/notes |
| P3 | P1 | `PrintManager`, `PrintProfile` resolver, engines interface; wrap `InvoicePrintPdfService` as DomPDF engine; `PdfRenderer` interface (+ `DompdfRenderer`) | Packing slip/logo/combined still print via old buttons through manager |
| P4 | P3 | `ProcessPrintJob` queue job, retry/backoff, `RawPrintService`, printer health check; old routes delegate to manager | Failed print → failed job → retry succeeds; sale unaffected |
| P5 | P2–P3 | `ReceiptEscPos` builder (80/58), settings options, golden-byte tests, drawer + cut; Latin receipt via ESC/POS | Receipt printed on Xprinter incl. barcode and cut |
| P6 | P2, P5 | Bangla receipt path (Blade → Chromium → raster → ESC/POS) + cache; font bundle (Noto Sans Bengali) | Bangla receipt prints correctly (visual check) |
| P7 | D41–46 | Receipt/Invoice data mapper from `invoice_items` snapshot (tax/discount/payments/loyalty); legacy invoices fall back to parsed text | Same invoice renders same numbers on screen, PDF and thermal |
| P8 | P4 | Settings UI: Printers tab (detect, test print/drawer/Bangla/barcode), Documents tab (profiles + preview) | Change printer in UI → next print uses it |
| P9 | P8 | Receipt layout tab (options + live preview), POS behaviour tab, Job history tab (retry/reprint with reason); remove old printer panel duplication | Toggling options changes preview and output |
| P10 | D52 | A4 templates (invoice, quotation, purchase, credit note, statements) with shared partials, watermark, terms, en/bn; `ChromiumRenderer` for Bangla; bulk zip job | A4 invoice en & bn identical numbers; PDFs download/email |
| P11 | D80 | POS auto-print, drawer on cash, credit-note receipt, Z-report, `SaleCompleted` listener | POS sale prints + drawer opens, once |
| P12 | D53, M-days | Mobile `POST /api/mobile/print`, print buttons in the app, QZ path report-back endpoint | Print from phone to shop printer |
| P13 | — | Docs: operator guide (printer setup, QZ cert, SumatraPDF, Chromium install), troubleshooting; Docker note (Chromium + fonts in image; printing from container needs host/IPP/CUPS) | Guide reviewed |

## 10. Deployment notes

- **Windows shop PC (current):** SumatraPDF present, printer shared by name; raw printing needs the printer shared (`\\localhost\Xprinter`) — documented in P13. Keep PHP and the printer on the same PC, or use QZ Tray from the cashier browser when the server is remote (production is `vamiro.shop` — server cannot reach a shop USB printer, so **QZ or a local print agent is the real path for production**; server_queue is for on-prem).
- **Docker/Linux:** install `chromium` + `fonts-noto` (Bengali) in the image for Browsershot; CUPS/IPP only if the printer is network-attached.
- Optional later: a tiny local **print agent** (Node/PHP) polling `print_jobs` (long-poll) so remote servers can print on shop printers without QZ licensing prompts.

## 11. Self-review against the request

| Request | Covered by |
|---|---|
| Thermal POS printer invoice printing | §4, §6, §7, P5–P6, P11 |
| POS settings | §3 (Printers, Documents, Receipt layout, POS behaviour), P8–P9 |
| Invoice via DomPDF generating | §5, §1 table, P3, P10 |
| Bangla correctness (DomPDF limitation) | §1, §4, P2, P6, P10, Review Focus |
| Works with new sale/POS/invoice items & tax/loyalty | P7, §2 receipt options |
| Mobile printing, multi-store readiness | §6, §2 `store_id`, P12 |
| Existing setup preserved | Global Constraints, P1 seeds, P3–P4 |
