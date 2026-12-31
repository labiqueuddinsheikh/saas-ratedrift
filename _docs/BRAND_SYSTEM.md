# Brand & Visual System — RateDrift

> **Role 05 — Brand, Logo & Anti-AI Visual Designer**
> **Project:** `2026-12-31-ratedrift`
> **Aesthetic Direction:** **Editorial Swiss Treasury Ledger**
> **Status:** LOCKED FOR ENGINEERING (Stage 3–5)

---

## 1. Brand Identity & Differentiation

- **Product Name:** **RateDrift** (`Rate` in bold `#121E19`, `Drift` in medium `#164E3B`)
- **Slug:** `ratedrift`
- **Tagline:** **Audit the date. Expose the spread.**
- **Supporting Elevator Line:** Official central bank exchange rates pinned to exact invoice and payout dates, with clear separation between market drift and processor spreads.
- **Voice Archetype:** Swiss Treasury Archivist — calm, exact, evidence led, pragmatic, never breathless.

### Portfolio Distinctness Check (vs. `projects-ledger.json`)

| Product | Palette Direction | Primary Font | Emblem Geometry |
|---|---|---|---|
| **KEVShield** (`2026-12-29`) | Warm Archival Paper (`#F7F5F0`), Industrial Vermilion (`#B92B27`), Deep Slate (`#16191D`) | Editorial Security Grotesk | Chamfered shield + reticle ring + red core dot |
| **GridWindow** (`2026-12-30`) | Cool Mineral Stone (`#F2F4F5`), Grid Petrol (`#0E4D64`), Surplus Emerald (`#0B6E4F`) | **Geist** | Industrial aperture + stepped tariff waveform |
| **RateDrift** (`2026-12-31`) | **Treasury Chalk (`#F7F7F2`), Sovereign Deep Pine (`#164E3B`), Burnished Brass (`#9A6700`)** | **Manrope** (+ **Geist Mono** tabular numbers) | **Two parallel drifting rate curves + vertical caliper audit ticks** inside `#164E3B` rounded badge |

Zero shared palettes, zero shared primary fonts, zero shared logo geometry.

---

## 2. Vector Logo & Favicon Specification

### Deliverable Files
- **Full Lockup (`public/assets/img/logo.svg`):** `164 × 52` (`viewBox="0 0 164 52"`)
  - Outer archival ivory lockup plate (`#FAFAF6`, `1px` all around `#DEDED5` border, `rx="16"`). Ensures the full lockup (emblem + wordmark) remains crisp on dark GitHub previews, light documentation pages, and printed audit sheets.
  - Inner sovereign deep pine badge plate (`#164E3B`, `36 × 36`, `8px` inset, `rx="8"` — exact nested radius rule `16 - 8 = 8`).
  - Two cubic Bezier curves pinned by three mathematically computed vertical audit ticks (`x = 12.5, 18, 23.5`):
    - **Primary ivory curve (`#FAFAF6`):** official central bank baseline rate.
    - **Secondary brass curve (`#E5BC63`):** settled payout rate drifting away over time.
    - **Terminal caliper nodes (`r = 1.9`):** mark the exact measured rate endpoints at `x = 28.5`.
  - Wordmark offset: `x = 56` (`8px` inset + `36px` badge + `12px` `Spacing-100` gap), `Manrope` fallback stack (`'Avenir Next', 'Segoe UI', system-ui, sans-serif`), `21px`, `Rate` (`700`, `#121E19`) + `Drift` (`500`, `#164E3B`).
- **Favicon (`public/assets/img/favicon.svg`):** `32 × 32` (`viewBox="0 0 32 32"`)
  - Sovereign deep pine `#164E3B` rounded square (`rx="8"`), optically thickened strokes (`2.4` ivory, `2.15` brass), two high-legibility audit ticks (`x = 11, 20.5`) and terminal caliper nodes (`x = 25.5`) so the mark stays distinct at `16 × 16` browser tab size.

### Usage Rules
- **Minimum standalone lockup width:** `132px` (never compress below `36px` height).
- **Clearspace:** Maintain at least `Spacing-200` (`16px`) clearspace around `logo.svg`.
- **In-app Navbar:** Use `logo.svg` directly at `height: 36px` or render the `#164E3B` `32 × 32` emblem (`rx="8"`) paired with live `Manrope` wordmark text (`Rate` `700`, `Drift` `500`) inside the header. Never recolor, skew, apply drop shadows, or overlay gradients on the emblem.
- **Standalone Dark/Light Viewers:** Do NOT strip the `#FAFAF6` outer plate from `logo.svg` so GitHub dark mode previews never swallow the `#121E19` wordmark.

---

## 3. Color System & Verified WCAG 2.1 Contrast

> **Flat backgrounds only.** Zero background gradients anywhere on the site or app surfaces.

### CSS Custom Properties (`:root`)

```css
:root {
  /* Surfaces (Flat Archival Ledger) */
  --bg: #F7F7F2;                  /* Treasury Chalk — main page canvas */
  --surface: #FFFFFF;             /* Pure Sheet — cards, tables, calculator panel */
  --surface-elevated: #FAFAF6;    /* Archival Ivory — nav bar, secondary wells, inset strips */

  /* Ink */
  --text: #121E19;                /* Deep Ledger Charcoal Green — primary copy & headings */
  --text-muted: #4E5D56;          /* Muted Ledger Sage — labels, secondary copy, headers */
  --text-subtle: #596760;         /* Archival Footnote — metadata & timestamps */

  /* Hairlines & Controls */
  --border: #DEDED5;              /* Structural hairline rule (all around cards ONLY) */
  --border-strong: #C6C6BA;       /* Table headers, emphasized card dividers */
  --border-control: #8A8A7D;      /* Form inputs & interactive control edges (WCAG 1.4.11 >= 3:1) */

  /* Sovereign Pine Primary Accent */
  --accent: #164E3B;              /* Primary actions, active nav state, official rate series */
  --accent-hover: #0F392B;        /* Hover & active fill for primary buttons */
  --accent-soft: #E8F0EC;         /* Official badge background, active row tint */

  /* Burnished Brass Secondary Audit Accent */
  --brass: #9A6700;               /* Icons, chart spread markers, large display callouts */
  --brass-text: #7D5300;          /* Small text inside --brass-soft pills (AA 5.91:1!) */
  --brass-soft: #F7EFE0;          /* Spread warning pill & tax date highlight surface */
  --brass-logo: #E5BC63;          /* Luminous brass strictly on --accent (#164E3B) emblem */

  /* Semantic Status */
  --success: #146346;             /* Alpine Gain, valid VIES VAT, healthy source feed */
  --warning: #9A6700;             /* Fee spread warning, fallback date, cached data */
  --danger: #A62C2B;              /* Audit Loss Brick, FX loss, invalid VAT, upstream error */
  --danger-soft: #F8E9E8;         /* Error alert background, loss badge fill */

  /* Accessibility Focus */
  --focus-ring: #164E3B;
}
```

### Mathematically Verified WCAG 2.1 Contrast Matrix

| Foreground | Background | Ratio | Rating | Permitted Use |
|---|---|---|---|---|
| `#121E19` (`--text`) | `#F7F7F2` (`--bg`) | **15.95:1** | AAA | Body copy, headings |
| `#121E19` (`--text`) | `#FFFFFF` (`--surface`) | **17.14:1** | AAA | Cards, tables, inputs |
| `#121E19` (`--text`) | `#FAFAF6` (`--surface-elevated`) | **16.38:1** | AAA | Header, inset strips |
| `#121E19` (`--text`) | `#E8F0EC` (`--accent-soft`) | **14.78:1** | AAA | Active rows, soft callouts |
| `#121E19` (`--text`) | `#F7EFE0` (`--brass-soft`) | **15.00:1** | AAA | Audit notes, warning callouts |
| `#121E19` (`--text`) | `#F8E9E8` (`--danger-soft`) | **14.53:1** | AAA | Error banner body text |
| `#4E5D56` (`--text-muted`) | `#F7F7F2` (`--bg`) | **6.46:1** | AA | Section descriptions |
| `#4E5D56` (`--text-muted`) | `#FFFFFF` (`--surface`) | **6.94:1** | AA | Form labels, helper captions |
| `#4E5D56` (`--text-muted`) | `#FAFAF6` (`--surface-elevated`) | **6.64:1** | AA | Footer, nav subtitles |
| `#4E5D56` (`--text-muted`) | `#E8F0EC` (`--accent-soft`) | **5.99:1** | AA | Secondary metadata on active rows |
| `#596760` (`--text-subtle`) | `#F7F7F2` (`--bg`) | **5.53:1** | AA | Timestamps, footnotes |
| `#596760` (`--text-subtle`) | `#FFFFFF` (`--surface`) | **5.94:1** | AA | Source citations in tables |
| `#164E3B` (`--accent`) | `#F7F7F2` (`--bg`) | **8.94:1** | AAA | Links, brand text |
| `#164E3B` (`--accent`) | `#FFFFFF` (`--surface`) | **9.60:1** | AAA | Focus ring, active tab |
| `#164E3B` (`--accent`) | `#E8F0EC` (`--accent-soft`) | **8.28:1** | AAA | Official source pills |
| `#FFFFFF` | `#164E3B` (`--accent`) | **9.60:1** | AAA | Primary button label |
| `#FFFFFF` | `#0F392B` (`--accent-hover`) | **12.80:1** | AAA | Primary button hover label |
| `#FAFAF6` | `#164E3B` (`--accent`) | **9.18:1** | AAA | Emblem ivory curve & ticks |
| `#E5BC63` (`--brass-logo`) | `#164E3B` (`--accent`) | **5.35:1** | AA | Emblem brass curve & caliper |
| `#9A6700` (`--brass`) | `#F7F7F2` (`--bg`) | **4.53:1** | AA | Direct text, icons, chart series |
| `#9A6700` (`--brass`) | `#FFFFFF` (`--surface`) | **4.87:1** | AA | Card icons, warning callouts |
| `#9A6700` (`--brass`) | `#FAFAF6` (`--surface-elevated`) | **4.65:1** | AA | Elevated bar indicators |
| `#7D5300` (`--brass-text`) | `#F7EFE0` (`--brass-soft`) | **5.91:1** | AA | **REQUIRED** for small text inside `--brass-soft` badges |
| `#7D5300` (`--brass-text`) | `#F7F7F2` (`--bg`) | **6.28:1** | AA | High contrast warning copy |
| `#146346` (`--success`) | `#F7F7F2` (`--bg`) | **6.73:1** | AA | Positive FX gain amounts |
| `#146346` (`--success`) | `#FFFFFF` (`--surface`) | **7.23:1** | AAA | Positive FX cells & status text |
| `#146346` (`--success`) | `#E8F0EC` (`--accent-soft`) | **6.24:1** | AA | Verified status pill text |
| `#A62C2B` (`--danger`) | `#F7F7F2` (`--bg`) | **6.48:1** | AA | Loss amounts & validation copy |
| `#A62C2B` (`--danger`) | `#FFFFFF` (`--surface`) | **6.96:1** | AA | Table loss cells |
| `#A62C2B` (`--danger`) | `#F8E9E8` (`--danger-soft`) | **5.90:1** | AA | Error & invalid VAT pill text |
| `#FFFFFF` | `#A62C2B` (`--danger`) | **6.96:1** | AA | Destructive button label |
| `#8A8A7D` (`--border-control`) | `#FFFFFF` (`--surface`) | **3.49:1** | AA UI | Input & select borders |
| `#8A8A7D` (`--border-control`) | `#F7F7F2` (`--bg`) | **3.25:1** | AA UI | Control outlines on canvas |

> **Critical Contrast Note:** `--brass` (`#9A6700`) measures `4.26:1` on `--brass-soft` (`#F7EFE0`), just under the `4.5:1` AA threshold for small text. Always pair `--brass-soft` backgrounds with **`--brass-text` (`#7D5300`)** (`5.91:1`) for labels and badge text. Never use `--border` (`#DEDED5`) as the sole indicator of a form control; inputs must use `--border-control` (`#8A8A7D`) or higher contrast on focus (`--focus-ring`).

### Dark Mode Ban Note
RateDrift ships as an **Editorial Light Treasury Ledger** first. Do NOT introduce glowing neon dark cyber themes. If an archival print or high-contrast surface is needed later, follow `SKILL.md` B4 dark ground constants strictly (`#000000`, `#181818`, `#1F1F1F`, `#272727`, `#313131`, `#131209`).

---

## 4. Typography System

### Approved Font Pairing
- **Primary Typeface:** **Manrope** (weights `400`, `500`, `600`, `700`) — geometric humanist authority designed for clean financial tables and calm editorial prose.
- **Data / Numeric Monospace (Functional Only):** **Geist Mono** (weights `400`, `500`, `600`) with `font-variant-numeric: tabular-nums` — strictly reserved for exchange rates, currency amounts, spreads, percentages, ISO dates, share tokens, latency metrics, and VIES VAT consultation IDs.

**Hard Typography Bans:**
- **NO** `Inter`, `Roboto`, `Arial`, `Open Sans`, or `Helvetica` anywhere in CSS stacks.
- **NO** italic styles (`font-style: italic` is strictly prohibited across the entire interface).
- **NO** ultra bold / black weights (`800` or `900`). Cap at `700` (wordmark/strong emphasis) and `600` (headings and buttons).
- **NO** arbitrary off-scale font sizes (`19px`, `22px`, `1.4rem`). Snap every size to the Tailwind scale below.
- **NO** orphaned final words: apply `text-wrap: balance` to headings and `text-wrap: pretty` to running body copy.

### Google Fonts Embed & Font Stacks

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
```

```css
:root {
  --font-sans: 'Manrope', 'Avenir Next', 'Segoe UI', system-ui, sans-serif;
  --font-mono: 'Geist Mono', ui-monospace, 'Cascadia Mono', 'SFMono-Regular', monospace;
}

.mono-num {
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
}
```

### Complete Named Type Scale (`landing-page-design` B1)

Apply these named kebab-case utility classes directly rather than scattering loose font sizes and weights.

| Named Style | CSS Class | Tailwind Step | Size / Line Height | Weight | Primary Usage |
|---|---|---|---|---|---|
| **Heading 1** | `.heading-1` | `text-6xl` | `60px / 60px` (`1`) | `600` | Desktop hero display heading (max width `680px`) |
| **Heading 2** | `.heading-2` | `text-5xl` | `48px / 48px` (`1`) | `600` | Mobile hero scale up / major editorial callout |
| **Heading 3** | `.heading-3` | `text-4xl` | `36px / 40px` | `600` | Primary section headings & B11 tagline reveal |
| **Heading 4** | `.heading-4` | `text-3xl` | `30px / 36px` | `600` | App page titles (`/ledger`, `/rates`, `/vat-check`) |
| **Heading 5** | `.heading-5` | `text-2xl` | `24px / 32px` | `600` | Receipt totals, KPI headline figures, modal titles |
| **Heading 6** | `.heading-6` | `text-xl` | `20px / 28px` | `600` | Major card headings & subsection headers |
| **Title 1** | `.title-1` | `text-xl` | `20px / 28px` | `500` | Feature highlight lead labels |
| **Title 2** | `.title-2` | `text-lg` | `18px / 28px` | `500` | Card lead titles, hero workbench header |
| **Title 3** | `.title-3` | `text-base` | `16px / 24px` | `500` | List item titles, FAQ questions |
| **Title 4** | `.title-4` | `text-sm` | `14px / 20px` | `500` | Navigation links, table column titles, form labels |
| **Title 5** | `.title-5` | `text-xs` | `12px / 16px` | `500` | Section overlines, grouped table subheaders |
| **Body 1** | `.body-1` | `text-base` | `16px / 24px` | `600` | Strong inline lead statements |
| **Body 2** | `.body-2` | `text-base` | `16px / 24px` | `500` | Emphasized running prose |
| **Body 3** | `.body-3` | `text-base` | `16px / 24px` | `400` | Hero subheading, prose paragraphs, FAQ answers |
| **Body 4** | `.body-4` | `text-sm` | `14px / 20px` | `600` | Primary numeric table cells, inline key figures |
| **Body 5** | `.body-5` | `text-sm` | `14px / 20px` | `500` | Standard table data, secondary alerts |
| **Body 6** | `.body-6` | `text-sm` | `14px / 20px` | `400` | Compact descriptions, help notes, audit logs |
| **Button-lg** | `.button-lg` | `text-lg` | `18px / 28px` | `600` | Hero conversion action (if large emphasis needed) |
| **Button-md** | `.button-md` | `text-base` | `16px / 24px` | `600` | Main buttons (default padding `8px 12px`) |
| **Button-sm** | `.button-sm` | `text-sm` | `14px / 20px` | `600` | Header buttons, table row actions, filter actions |
| **Button-Xsm** | `.button-xsm` | `text-xs` | `12px / 16px` | `600` | Inline copy link, compact pill action |
| **Caption 1** | `.caption-1` | `text-sm` | `14px / 20px` | `500` | Status banner labels, proof strip copy |
| **Caption 2** | `.caption-2` | `text-sm` | `14px / 20px` | `400` | Form helper text, empty state secondary note |
| **Caption 3** | `.caption-3` | `text-xs` | `12px / 16px` | `600` | Semantic badges (`Official ECB`, `Fallback Date`, `Spread`) |
| **Caption 4** | `.caption-4` | `text-xs` | `12px / 16px` | `500` | Chart axis ticks, table source tags |
| **Caption 5** | `.caption-5` | `text-xs` | `12px / 16px` | `400` | Legal footer links, cache timestamps, consultation IDs |

> **Mobile Scaling (`<= 640px`):** Map hero H1 from `.heading-1` (`60 / 60`) down to `.heading-3` (`36 / 40`) on `390px` phones so the primary FX Slippage Auditor stays visible above or right beneath the first fold without awkward breaks.

---

## 5. Spacing, Corner Radius, Borders & Elevation

### Strict Spacing Scale (Only These Values)

```css
:root {
  --space-0: 0px;      /* Spacing-0 */
  --space-25: 2px;     /* Spacing-25 */
  --space-50: 4px;     /* Spacing-50 */
  --space-75: 8px;     /* Spacing-75 */
  --space-100: 12px;   /* Spacing-100 */
  --space-200: 16px;   /* Spacing-200 */
  --space-300: 24px;   /* Spacing-300 */
  --space-400: 32px;   /* Spacing-400 */
  --space-500: 40px;   /* Spacing-400 + 8 */
  --space-600: 48px;   /* Spacing-600 */
  --space-700: 64px;   /* Spacing-700 */
  --space-800: 80px;   /* Spacing-800 */
  --space-900: 96px;   /* Spacing-900 */
}
```

- **Main buttons (`.btn-primary`, `.btn-secondary`):** `padding: 8px 12px;` (`Spacing-75` vertical, `Spacing-100` horizontal). Larger hero or bar buttons may scale vertically/horizontally only along the table above (e.g., `12px 16px` for `.button-lg`).
- **Section vertical rhythm:** `64px` (`Spacing-700`) mobile, `80px` to `96px` (`Spacing-800` / `Spacing-900`) desktop.
- **Card internal padding:** `16px` (`Spacing-200`) compact cards, `24px` (`Spacing-300`) workbench panels.
- **Container max width:** `1200px` centered with `16px` (`Spacing-200`) mobile gutters and `32px` (`Spacing-400`) desktop gutters.

### Nested Corner Radius Formula (`SKILL.md` B3)

Only use Tailwind radius values (`0`, `2px`, `4px`, `6px`, `8px`, `12px`, `16px`, `24px`, `9999px`).
Whenever an element sits inside another rounded container with `gap < 32px`:

```
inner_radius = outer_radius - gap   (apply when result > 2px)
```

| Parent Container | Outer Radius | Internal Gap / Padding | Child Radius |
|---|---|---|---|
| Logo lockup plate (`logo.svg`) | `16px` (`rounded-2xl`) | `8px` (`Spacing-75`) | `8px` (`rounded-lg`) pine badge |
| Floating navigation pill | `16px` (`rounded-2xl`) | `8px` (`Spacing-75`) | `8px` (`rounded-lg`) active link / button |
| FX Auditor workbench sheet | `16px` (`rounded-2xl`) | `8px` (`Spacing-75`) | `8px` (`rounded-lg`) inner currency group |
| Audit result summary card | `16px` (`rounded-2xl`) | `12px` (`Spacing-100`) | `4px` (`rounded`) nested KPI row |
| Standard metric card / panel | `12px` (`rounded-xl`) | `4px` (`Spacing-50`) | `8px` (`rounded-lg`) active toggle tab |
| Input fields & buttons | `8px` (`rounded-lg`) | standalone | — |
| Status badges / pills | `9999px` (`rounded-full`) | standalone compact | — |

### Borders, Flat Surfaces & Shadows
- **All around borders ONLY:** Every bordered card, alert box, summary tile, and workbench panel MUST carry `border: 1px solid var(--border)` on all four sides. **NEVER** apply single-sided card borders (`border-left: 4px solid ...` or `border-top: 3px solid ...`).
- Horizontal dividers (`border-bottom: 1px solid var(--border)`) are allowed strictly for `<tr>` table rows inside a full-bordered wrapper and structural `<hr>` ledger separators.
- **Flat backgrounds ONLY:** Zero CSS `linear-gradient()` or `radial-gradient()` on page backgrounds, hero bands, cards, navbars, or buttons.
- **Minimal archival elevation:** Primary hierarchy uses flat color contrast (`#F7F7F2` vs `#FFFFFF`) plus `1px` hairlines (`#DEDED5`). Only floating overlays (floating nav bar, popovers, modal sheet, mobile menu) may use subtle neutral elevation:
  - `--shadow-float: 0 4px 16px rgba(18, 30, 25, 0.06);`
  - **Zero** colored shadows, zero neon glows, zero frosted glassmorphism card grids.

---

## 6. Layout, Hero & Mandatory Tagline Reveal Rules

### Hero Section (`SKILL.md` B5)
- **Max width `680px`** on both hero `Heading 1` and hero subheading.
- **Meaningful manual line breaks** (never split a noun phrase awkwardly):
  ```
  Audit every invoice at
  its exact official rate date.
  ```
- **Hero Heading 1 color:** Either solid deep ink `#121E19` OR the single permitted text-only gradient per `SKILL.md` B5:
  ```css
  .hero-heading {
    background: linear-gradient(90deg, #000000 0%, #666666 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
  }
  ```
  *(Use this gradient ONLY on the hero `<h1>` text itself, never on backgrounds or UI cards. Prefer crisp `#121E19` inside `@media print` and high-contrast modes.)*
- **Above-the-fold priority:** Pair the concise hero copy + live proof strip (*"Official central bank reference data refreshed from Frankfurter and ECB"*) directly beside or right above the live **FX Slippage Auditor** workbench so visitors calculate real drift within seconds without forced signup.

### Mandatory Word-by-Word Tagline Reveal Section (`SKILL.md` B11)
- Placed **separate from the hero** (mid-page argument, after Benefits and How It Works).
- **Style:** `.heading-3` (`36px / 40px`, semibold, max-width `680px`, `text-wrap: balance`, meaningful breaks).
- **Approved Reveal Copy (Zero Hyphens, Zero Buzzwords, Zero Fake Stats):**
  ```
  Most bookkeeping tools rewrite your past
  with today's exchange rate. RateDrift locks
  every invoice to official central bank history
  so market drift and bank spreads stand apart.
  ```
- **Reveal Behavior:**
  - Each word renders in its own `<span class="reveal-word">`, starting at `opacity: 0.28` of `--text` (`#121E19`).
  - As each word crosses the viewport trigger line, transition `opacity` to `1` in reading order using `--ease-base` (`cubic-bezier(0.22, 1, 0.36, 1)`), never linear and never flipping the whole block at once.
  - Trigger via `IntersectionObserver` per word or a single `requestAnimationFrame` throttled scroll handler (never unthrottled `scroll` listener).
  - Under `prefers-reduced-motion: reduce`, render all words immediately at `opacity: 1`.

---

## 7. Motion & Interactive States (`SKILL.md` B7 & B9)

### Motion Tokens

```css
:root {
  --ease-base: cubic-bezier(0.22, 1, 0.36, 1);
  --duration-hover: 300ms;     /* Color & opacity hover transitions (min 200ms) */
  --duration-layout: 500ms;    /* Layout, drawer, menu toggle transitions */
  --duration-reveal: 700ms;    /* Scroll reveals (600–800ms range) */
}

@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    transition-duration: 180ms !important;
    transform: none !important;
  }
}
```

- Animate **only** `transform` and `opacity`. Never animate `width`, `height`, `top`, or `left`.
- **Floating Navigation Bar:** Compact bar sitting off the top edge (`margin-top: 12px` / `Spacing-100`), centered and sized to content on desktop, translucent elevated chalk `rgba(250, 250, 246, 0.90)` + `backdrop-filter: blur(10px)` + all-around `1px solid var(--border)` hairline + `rounded-2xl` (`16px`).
- **Mobile Navigation Drawer (`<= 768px`):** Full-height panel (`background: rgba(247, 247, 242, 0.96)`, strong blur). Animated menu toggle morphs between two/three crisp SVG bars and close X on `--ease-base`. Links enter sequentially moving up `24px` (`Spacing-300`), fading in with `60ms` stagger capped at `400ms` total.
- **Scroll Reveals:** Sections rise `32px` (`Spacing-400`) and fade from `0` to `1` once via `IntersectionObserver` (`threshold: 0.12`). Do not replay on scroll back up.

### Required Interactive State Matrix
- **Hover:** Background shifts (`--accent` → `--accent-hover`, `--surface` → `--surface-elevated`) over `300ms --ease-base`.
- **Active:** `transform: scale(0.98)` or `translateY(1px)` tactile press response.
- **Focus:** `outline: 2px solid var(--focus-ring); outline-offset: 2px;` on `:focus-visible`. Never remove outlines without replacement.
- **Loading:** Layout-matched rectangular skeleton blocks (`#EAEAE2` pulse opacity `0.6 ↔ 1.0`) — zero spinning circles.
- **Empty:** Composed archival getting-started card with a Phosphor icon, clear sentence, and one explicit CTA (e.g., `/ledger` empty state offers *"Audit your first invoice"* — zero fake seed rows).
- **Error:** Inline `--danger-soft` bordered banner with `--danger` icon and calm corrective instruction. Zero `window.alert()`.
- **Active Nav:** Mark the current route with `aria-current="page"`, `--accent-soft` fill, and `--accent` text.

---

## 8. Iconography Specification (Phosphor Inline SVGs Only)

- **Library:** **Phosphor Icons** (`regular` weight, crisp inline `<svg>` with `stroke="currentColor"`, `stroke-width="1.75"`, `stroke-linecap="round"`, `stroke-linejoin="round"`, `fill="none"`, `viewBox="0 0 256 256"`).
- **Standard sizes:** `16px` inside badges/buttons, `20px` in nav/inputs, `24px` in empty states/feature blocks.
- **Strictly Banned:** Emojis as UI icons, Material Icons, Material Symbols.

| UI Context / Action | Phosphor Icon | Color Token |
|---|---|---|
| FX Slippage Auditor / Calc | `calculator` | `--accent` |
| Invoice Audit Ledger | `notebook` / `receipt` | `--accent` |
| Live Rates & Historical Chart | `chart-line-up` | `--accent` |
| EU / UK VAT Pre-Check | `shield-check` | `--success` |
| Multi-Source Resilience Health | `database` / `pulse` | `--accent` |
| Exchange Pair Swap | `arrows-left-right` | `--text-muted` |
| Fallback Business Day Date | `calendar-blank` | `--brass` |
| Processor Spread Warning | `warning-circle` | `--brass` |
| Negative FX Loss / Error | `trend-down` / `x-circle` | `--danger` |
| Positive FX Gain / Verified | `trend-up` / `check-circle` | `--success` |
| CSV Accountant Export | `download-simple` | `--text` |
| Share Audit Receipt Link | `link` / `share-network` | `--accent` |
| Print Audit Receipt | `printer` | `--text` |
| Target Rate Alert Bell | `bell` | `--brass` |
| Refresh Live Feeds | `arrows-clockwise` | `--text-muted` |
| Navigation Menu / Close | Custom 2-line animated SVG toggle (`x` / `list`) | `--text` |

---

## 9. Tone of Voice & Anti-AI Copywriting Rules

### Mandatory Copy Rules
1. **Zero hyphens (`-`) inside UI headings, body prose, buttons, or labels.** Rewrite naturally (for example write *"central bank"* instead of hyphenated forms, *"date aware"* instead of hyphenated forms, *"reverse charge"* instead of hyphenated forms). Note: negative currency readouts like `-$142.30` and ISO dates `2026-12-31` in numeric monospace cells are numeric data, not prose.
2. **Zero banned AI filler words:** Never write *"revolutionize"*, *"supercharge"*, *"cutting edge"*, *"effortless"*, *"transform your workflow"*, *"take it to the next level"*, *"harness the power"*, *"world class"*, *"unleash"*, or *"synergy"*.
3. **Zero invented stats or fake testimonials:** Cite only live API dates, verified central bank feed names, and real user calculations.
4. **Sentence case** on all headings, buttons, and labels.
5. **Calm, specific system messages:** No exclamation marks, no cute humor. State what happened and what the user can do next.

### Concrete Microcopy Reference Table

| UI Element | Approved RateDrift Copy (Human, Hyphen Free) | Rejected AI Copy (Never Use) |
|---|---|---|
| **Tagline** | `Audit the date. Expose the spread.` | `Supercharge your global FX workflow effortlessly!` |
| **Hero Headline** | `Audit every invoice at its exact official rate date.` | `Revolutionize Cross-Border Currency Synergy` |
| **Hero Subheading** | `Compare official central bank rates on your issue date and payment date, then separate real currency drift from hidden bank spreads.` | `Harness the power of next-gen FX intelligence to take your accounting to the next level.` |
| **Primary CTA** | `Calculate slippage receipt` | `Get started free!` |
| **Secondary Action** | `Open audit ledger` | `Learn more` |
| **Live Proof Strip** | `Official reference data synced from Frankfurter and ECB` | `Trusted by 10,000+ world-class finance teams!` |
| **Weekend Fallback Note** | `Markets were closed on this date. Using the prior official business day rate.` | `Oops! No rate found for that weekend day.` |
| **Share Receipt Summary** | `Official market drift changed value by $142.30. Payment spread reduced payout by $96.40.` | `Whoa! You just uncovered massive hidden fees!` |
| **Empty Ledger State** | `No invoices recorded yet. Run your first official rate check to build a clean tax audit trail.` | `Nothing here yet! Let's crush your books!` |
| **Upstream Feed Fallback** | `Live feed paused briefly. Showing the last cached official snapshot from 2026 12 31.` | `Something went wrong. Please try again later!` |
| **VAT Format Only Notice** | `Format check passed. Official live registry confirmation is unavailable for this country code.` | `Verified and world-class compliant!` |
| **Invalid Input Error** | `Enter an invoice amount greater than zero before running the audit.` | `Oops! Invalid number!` |
| **Button Confirmation** | `Receipt link copied to clipboard.` | `Awesome! Link copied!` |
| **CSV Export Label** | `Export accountant CSV` | `Download magical spreadsheet` |
| **404 Heading** | `That ledger sheet could not be found.` | `Whoopsie! Page lost in cyberspace!` |

---

## 10. Ship & Accessibility Checklist (for Engineers & QA)

- [ ] `logo.svg` and `favicon.svg` wired in `<head>` and header; OG meta tags + `<title>` + meta description set.
- [ ] All text colors pass WCAG AA `>= 4.5:1` (using `--brass-text` `#7D5300` on `--brass-soft` pills!).
- [ ] `Manrope` + `Geist Mono` (`tabular-nums`) loaded; zero `Inter`/`Roboto`/`Arial`/`Open Sans`/`Helvetica`; zero italics; zero weight `900`.
- [ ] Named CSS type classes (`.heading-1`..`.caption-5`) defined once and reused cleanly.
- [ ] Spacing values resolve strictly to `0, 2, 4, 8, 12, 16, 24, 32, 40, 48, 64, 80, 96px`.
- [ ] Nested radii honor `inner = outer - gap` when `gap < 32px`.
- [ ] Zero background gradients; zero single-sided card borders; zero emoji icons; zero Material icons.
- [ ] Floating desktop nav, animated menu toggle, full-height mobile drawer (`390 × 844` zero horizontal overflow).
- [ ] Mandatory B11 word-by-word tagline reveal implemented with `IntersectionObserver` + `prefers-reduced-motion`.
- [ ] Skip to content link, semantic HTML5 landmarks, inline validation, skeleton loaders, composed empty states, custom `/404`, `/privacy`, `/terms`.
