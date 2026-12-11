# Gift Vouchers for Amelia

Sell gift vouchers for your [Amelia](https://wpamelia.com/) services and events through WooCommerce. Every paid order automatically creates a **single-use Amelia coupon** restricted to the purchased service or event, emails the code to the buyer, and lists it on the order.

> Requires **WooCommerce** and the **Amelia** booking plugin.

---

## How it works

```
Customer buys a voucher product   ──►  WooCommerce order (paid)
        │
        ▼
For each purchased voucher, the plugin creates an Amelia coupon:
   • service: 100 % discount, restricted to that service
   • event:   fixed deduction worth one place, restricted to
              every occurrence of that event series
   • single use (limit = 1)
   • expires after N months (default 6), or never ("Vouchers never expire" setting)
        │
        ▼
Code emailed to the buyer  +  added to the admin "New order" email  +  saved on the order
        │
        ▼
Recipient books the service/event in Amelia and enters the code  ──►  0 € to pay
```

Amelia natively enforces the expiry date, the single-use limit (it counts the bookings that reference the coupon) and the service/event restriction, so the plugin only has to create the coupon rows correctly.

### Design notes

- **One code per service purchased** (and per quantity unit). An Amelia coupon is consumed by a single booking and holds no running balance, so covering two services requires two codes.
- **Services: 100 % discount** (not a fixed amount): the voucher always covers the whole service, regardless of later price changes.
- **Events: fixed deduction = one place.** Amelia multiplies the event price by the number of persons booked, so a 100 % discount would make every extra place free too. The deduction is the product price at purchase time (event price, or the cheapest enabled ticket with custom pricing).
- **Recurring events**: Amelia stores one `amelia_events` row per occurrence (`parentId` = first occurrence) and checks the coupon against the booked occurrence, so the coupon is linked to every row of the series in `amelia_coupons_to_events`. A product maps to the series root ID (`_amelia_event_id` meta).
- Only events with an approved, visible occurrence that has not ended are listed. Published products of events that drop out of that list are set to draft on the next save.
- Voucher products are **virtual** and **sold individually** (quantity locked to 1, enforced server-side via the `woocommerce_is_sold_individually` filter).
- Amelia stores/compares coupon dates in **UTC**; the plugin writes `expirationDate` in UTC (or NULL when vouchers never expire — Amelia treats NULL as no expiry) and leaves `startDate` null (valid immediately).

## Requirements

| | |
|---|---|
| WordPress | 6.0+ |
| PHP | 7.4+ |
| WooCommerce | active |
| Amelia | active |
| Payment | a configured WooCommerce gateway |

## Installation

1. Download the latest release ZIP (or clone this repo into `wp-content/plugins/`).
2. Activate **Gift Vouchers for Amelia** in *Plugins*.
3. Open **WooCommerce → Gift Vouchers** and:
   - set the **validity duration** (default 6 months) and the **booking page URL**;
   - tick the services and events you want to sell as vouchers and **save** (this creates/publishes one WooCommerce product per checked item).
4. The public listing page is created automatically at `/gift-vouchers/`.

## Configuration

All settings live under **WooCommerce → Gift Vouchers**:

- **Validity (months)** — how long a generated code stays valid after purchase.
- **Vouchers never expire** — no expiry date on the coupon, in the emails or on the printable voucher (for jurisdictions such as Ontario where gift cards may not expire). Only affects codes generated afterwards.
- **Booking page URL** — the link included in the buyer email so the recipient can redeem the code.
- **Service checklist** — checked = a published voucher product exists; unchecking sets the product back to *draft* (reversible, non-destructive).

### Filters

| Filter | Default | Description |
|---|---|---|
| `gvfa_code_prefix` | `GIFT-` | Prefix used for generated coupon codes. |
| `gvfa_voucher_background` | background chosen in the settings, else bundled JPG | Path to the printable-voucher background image (JPEG, PNG or WebP). Overrides the setting. |

### Printable voucher

When enabled (WooCommerce → Gift Vouchers), a gold gift-voucher **image** is generated per code (GD, over the bundled background in `assets/`) and attached to the buyer email. The message and footer are editable in the settings; use `{months}` in the message for the validity duration and `{expiry}` for the expiry date. When vouchers never expire, paragraphs containing either placeholder are left out. Requires the PHP GD extension with FreeType.

Branding, in the same settings:
- **Voucher background**: any image from the media library (JPEG, PNG or WebP, landscape, ideally ≥ 1500 × 1060 px). Transparency is flattened onto white. The design should include its own logo/title and leave a clear area from about 45% of the height down, where the text is printed.
- **Text position**: left, centre or right part of the image (right fits the bundled design).
- **Text colours**: main (service name, code) and accent (labels, message, footer, code frame). The code box is a pale tint of the accent colour; the code switches to dark grey if the main colour is too light to read on it.
- **Preview the voucher**: opens a sample voucher rendered with the saved settings.

With the bundled background, the title ("Gift Voucher", translated) is drawn in Great Vibes (SIL OFL, `assets/fonts/GreatVibes-OFL.txt`); a custom background is expected to carry its own title. The default message is translatable and the default footer is empty.

## Development

```bash
composer install          # install dev tooling
composer phpcs            # WordPress + VIP coding standards
composer phpstan          # static analysis
composer lint             # php -l on every file
```

CI runs the same checks on every push / pull request (see `.github/workflows/ci.yml`) across the supported PHP versions.

### Coding standards

- **PHPCS** with `WordPress-Extra` + `WordPress-Docs` + `WordPress-VIP-Go`.
  The plugin reads and writes Amelia's custom tables directly (Amelia exposes no public API for coupons); those unavoidable direct queries are annotated with justified `phpcs:ignore` comments.
- **PHPStan** (level in `phpstan.neon.dist`) with WordPress and WooCommerce stubs.

## Translations

The plugin is written in English and is fully translatable (text domain `gift-vouchers-for-amelia`). Translation files live in `languages/`:

- `gift-vouchers-for-amelia.pot` — template
- `gift-vouchers-for-amelia-fr_FR.po` / `.mo` — French translation (bundled)

To add a language, copy the `.pot` to `gift-vouchers-for-amelia-{locale}.po`, translate, and compile with `wp i18n make-mo languages/` (or `msgfmt`). To regenerate the template after changing strings: `wp i18n make-pot . languages/gift-vouchers-for-amelia.pot`.

## Uninstall

Removing the plugin deletes only its own option. Products, the vouchers page and any generated Amelia coupons are intentionally left intact.

## License

[GPL-2.0-or-later](LICENSE).
