(the module's `art` key `variant`) | `travel` |# Resurrection UI design spec

The design contract every UI change builds to: written for Phase 5, and kept current since. One dark fantasy UI replaces
all 1.1.2 skins (`PHASE5-TASK1-DIRECTION-20261030.md`); from Phase 5 task 15 it is the only template, and the skins and
skin selection are gone (see "One template" under Components). The plan and the order of work are in
`PHASE5-UI-PLAN-20261030.md`.

Values marked **approved** are the ones Jim approved in the mockups on 2026-10-30. Use them exactly. Phase 5 task 3
(2026-10-30) corrected the values that had drifted from the approved mockup: the radii, the page title, the story text,
the key badge, the bars, the column gutter, the UI text size and the frame's measurements. Each is marked "mockup" below,
with the value task 1 or 2 had set; the reasons are in `PHASE5-TASK3-TEMPLATE-20261030.md`. Values marked
**set here** were chosen in Phase 5 task 1 to complete the system; a later task may tune them, and records the change
here when it does. Changing an approved value needs Jim.

`assets/ui/tokens.css` holds every value below as a CSS custom property, and styles every color code class
(Phase 5 task 2). `tests/tooling/test_ui_tokens.py` keeps the file and this spec equal: it reads the tables below
(every row whose first cell is a `--token`, and the color code table), and checks contrast.

## Palette (approved)

| Token | Value | Use | Text |
|---|---|---|---|
| `--ground` | `#0D1117` | Page background | no |
| `--header` | `#111722` | Header bar, footer, phone tab bar | no |
| `--panel` | `#151C28` | Nav, content and character panels. The reference color for text contrast | no |
| `--raised` | `#1C2433` | Table heading rows (labels only; task 9: inputs `--panel`, buttons unfilled); stat tiles until issue #94 | no |
| `--track` | `#232D3F` | Empty part of a bar (HP, XP) | no |
| `--border` | `#2E3A50` | Panel and row borders (decorative) | no |
| `--input-border` | `#56688A` | Input, button and key-badge outlines | no |
| `--text` | `#E4EAF4` | Body text | yes |
| `--muted` | `#9AA8BF` | Labels, secondary text, the footer | yes |
| `--accent` | `#D9A84E` | Ember gold: primary action fill, links, focus ring, key badges | yes |
| `--accent-hover` | `#F0C46E` | Hover and pressed state of the accent | yes |
| `--health` | `#7FB069` | The player's HP bar and healing | yes |
| `--foe` | `#C9553D` | Enemies' HP bars and foe markers | no |
| `--damage` | `#E8826A` | Damage numbers and damage text | yes |
| `--magic` | `#8FB8D9` | Magic, buffs, specialty effects | yes |
| `--narrative` | `#9CCB8A` | Narrative green: story highlights | yes |

Since maintenance task 27 (2026-12-07, `docs/MAINT27-20261207.md`) this modified version uses a blue palette: the nine
surface, border and text tokens above are midnight blue in place of the approved browns, and the accent and the
status colors are unchanged. The ratios below are the blue values; the notes after them record the approved browns.

"Text" marks the tokens used for text. Each clears 4.5:1 on `--panel` and on `--raised` (WCAG 2.x ratio):

| Token | On panel | On raised |
|---|---|---|
| `text` | 14.14 | 12.87 |
| `muted` | 7.10 | 6.47 |
| `accent` | 7.86 | 7.16 |
| `accent-hover` | 10.44 | 9.50 |
| `health` | 6.77 | 6.16 |
| `damage` | 6.37 | 5.80 |
| `magic` | 8.16 | 7.43 |
| `narrative` | 9.22 | 8.39 |

Text on an accent fill (`--ground` on `--accent`): 8.71. No approved value had to change to pass on `--raised`.

Not for text:

- `--foe` is 4.08:1 on the panel, under 4.5. Jim confirmed on 2026-10-30: bars, fills and markers only (3.42:1
  against `--track`, which clears the 3:1 non-text rule). Text about damage uses `--damage`.
- `--input-border` was `#4A4235` (1.79:1). Jim's decision, 2026-10-30: `#6E6452`, so input, button and key-badge
  outlines clear the 3:1 non-text rule against the panel they sit on (3.04:1; 2.78:1 against their own `--raised`
  fill, which is the inside of the control, not its surroundings).
- `--border` stays `#3A3329` (1.42:1): panel and row borders are decorative, never the only sign of a control.
- **Inputs and outlined controls never sit on a `--raised` fill** (Jim, 2026-10-30, task 3). `--input-border` is
  3.04:1 against `--panel` but 2.78:1 against `--raised`, so a control is placed on `--panel`, `--header` or `--ground`
  (all darker, so the outline clears 3:1), never on a hovered row or another raised surface. Table rows
  therefore use no `--raised` fill: striped rows alternate `--panel` and `--header`. The one exception (task 9) is a
  table's heading row (`trhead`), which holds labels only, never a control.

## Type (approved)

All three families are SIL Open Font License. The woff2 files are self-hosted with their OFL texts (Phase 5 task 2).
The game makes no third-party font or CDN request.

| Family | Weights | Use |
|---|---|---|
| Cinzel | 500, 700 | Titles, character and creature names, section labels, uppercase tracked labels (nav group headings, stat labels) |
| Alegreya | 400, 500, italic | Narrative and story text: the page content `output()` produces, commentary, MoTD bodies |
| Alegreya Sans | 400, 500, 700 | Navigation, stats, forms, buttons, tables, the footer |

The files: `assets/fonts/<family>/`, woff2 only, latin and latin-ext subsets, each family's `OFL.txt` beside them;
`assets/ui/fonts.css` holds the `@font-face` rules (relative URLs and `font-display: swap`). Since Phase 6 task 18 each
URL carries `?v=` and a hash of its file. Sources, versions and checksums: `THIRD-PARTY-LICENSES.md`.

Fallback stacks (set here) and weights, as tokens:

| Token | Value |
|---|---|
| `--font-display` | `'Cinzel', Georgia, 'Times New Roman', serif` |
| `--font-story` | `'Alegreya', Georgia, serif` |
| `--font-ui` | `'Alegreya Sans', system-ui, -apple-system, 'Segoe UI', sans-serif` |
| `--weight-display` | `500` |
| `--weight-display-bold` | `700` |
| `--weight-story` | `400` |
| `--weight-story-medium` | `500` |
| `--weight-ui` | `400` |
| `--weight-ui-medium` | `500` |
| `--weight-ui-bold` | `700` |

Scale (set here). Text never goes below 13px:

| Token | Value | Use |
|---|---|---|
| `--size-body` | `19px` | Story text (Alegreya), desktop (mockup; was 16px) |
| `--leading-body` | `1.65` | Its line height (mockup; was 1.55) |
| `--size-body-phone` | `17px` | Story text on a phone (mockup) |
| `--leading-body-phone` | `1.6` | Its line height on a phone (mockup) |
| `--size-ui` | `16px` | UI text (Alegreya Sans), the page's base size (mockup; was 15px) |
| `--leading-ui` | `1.4` | Its line height |
| `--size-small` | `13px` | Footer, key badges |
| `--size-title` | `34px` | Page title, Cinzel 700, desktop (mockup; was 26px) |
| `--size-title-phone` | `24px` | Page title on a phone (mockup) |
| `--tracking-title` | `0.03em` | Page title letter spacing (mockup) |
| `--size-heading` | `18px` | Section heading, Cinzel 700 |
| `--size-label` | `13px` | Uppercase labels, Cinzel 500 (task 1 said 12px, which broke the 13px floor; task 2 set 13px) |
| `--tracking-label` | `0.12em` | Their letter spacing |
| `--tracking-nav-heading` | `0.16em` | Nav group headings: Cinzel 700, `--size-label`, uppercase, `--muted` (mockup) |
| `--size-panel-name` | `20px` | The character's name in the character panel, Cinzel 700, `--text` (mockup, task 7) |
| `--size-panel-sub` | `14px` | The line under it, "Level 7 Elf · Mystical Powers", `--muted` (mockup, task 7) |
| `--size-tile-value` | `18px` | A staff health tile's state and a queue's count, Alegreya Sans 700 (a stat tile's value from task 7 until issue #94) |
| `--size-phone-name` | `17px` | The character's name in the phone header, Cinzel 700, one line (mockup, task 8) |

## Color codes (approved values, plus the rest set here)

The LoGD color codes keep their characters and meanings. `appoencode()` (`lib/output.php`) still turns each into a
`<span class='…'>`; only the CSS values change. The new template is a standards-mode page (`<!DOCTYPE html>`), where
class selectors are case-sensitive: the CSS must use the exact class names `appoencode()` writes (for example
`colBlueViolet`, which several 1.1.2 skins spelled `colblueviolet` and only matched in quirks mode).

Every value clears 4.5:1 on `--panel` and on `--raised`.

**The quieter palette** (Jim, 2026-10-30, Phase 5 task 4): same codes, same meanings, lower saturation, pulled toward
parchment. Jim approved the 17 values marked "approved (Jim, task 4)". The other 24 codes were retuned by the same rule
(`PHASE5-TASK4-HEADER-FOOTER-20261030.md`, "The palette"): saturation scaled by 0.5 for cool hues and 0.8 for warm
ones (red to yellow), lightness up 0.02, hue nudged a few degrees toward parchment, then adjusted where needed so each
code stays distinct from every other (CIE76 distance 5 or more; only Jim's `` `4 `` and `` `$ `` pair sits closer, at
4.66). `tests/tooling/test_ui_tokens.py` pins Jim's values and checks the rule, the distances and the contrast.

| Code | Class | Value | On panel | On raised | Source |
|---|---|---|---|---|---|
| `` `1 `` | `colDkBlue` | `#8FA3C4` | 6.91 | 6.33 | approved (Jim, task 4) |
| `` `! `` | `colLtBlue` | `#A9B8D4` | 8.84 | 8.09 | approved (Jim, task 4) |
| `` `2 `` | `colDkGreen` | `#86A877` | 6.64 | 6.08 | approved (Jim, task 4) |
| `` `@ `` | `colLtGreen` | `#9CCB8A` | 9.54 | 8.73 | approved (Jim, task 4: unchanged) |
| `` `3 `` | `colDkCyan` | `#7FAAA3` | 6.89 | 6.31 | approved (Jim, task 4) |
| `` `# `` | `colLtCyan` | `#A3C4BE` | 9.43 | 8.64 | approved (Jim, task 4) |
| `` `4 `` | `colDkRed` | `#D9775E` | 5.69 | 5.21 | approved (Jim, task 4) |
| `` `$ `` | `colLtRed` | `#E8826A` | 6.60 | 6.04 | approved (Jim, task 4: unchanged) |
| `` `5 `` | `colDkMagenta` | `#B49AB8` | 6.95 | 6.37 | approved (Jim, task 4) |
| `` `% `` | `colLtMagenta` | `#CDB0C2` | 8.91 | 8.16 | approved (Jim, task 4) |
| `` `6 `` | `colDkYellow` | `#C9B47A` | 8.67 | 7.94 | approved (Jim, task 4) |
| `` `^ `` | `colLtYellow` | `#E3CF9A` | 11.50 | 10.53 | approved (Jim, task 4) |
| `` `7 `` | `colDkWhite` | `#C9C0AE` | 9.80 | 8.97 | approved (Jim, task 4) |
| `` `& `` | `colLtWhite` | `#F4EEE2` | 15.31 | 14.02 | approved (Jim, task 4: unchanged) |
| `` `) `` | `colLtBlack` | `#9A917F` | 5.67 | 5.19 | approved (Jim, task 4) |
| `` `q `` | `colDkOrange` | `#C4936A` | 6.51 | 5.96 | approved (Jim, task 4) |
| `` `Q `` | `colLtOrange` | `#DDA878` | 8.38 | 7.67 | approved (Jim, task 4) |
| `` `~ `` | `colBlack` | `#938E85` | 5.43 | 4.97 | set here (task 4: quieted by the rule). Black is unreadable on a dark panel, so a dark legible warm grey, darker than `` `7 `` and `` `) `` |
| `` `e `` | `colDkRust` | `#B7938C` | 6.37 | 5.84 | set here (task 4: quieted by the rule) |
| `` `E `` | `colLtRust` | `#D2B0A8` | 8.86 | 8.11 | set here (task 4: quieted by the rule) |
| `` `g `` | `colXLtGreen` | `#C4D8BC` | 11.70 | 10.72 | set here (task 4: quieted by the rule) |
| `` `G `` | `colXLtGreen` | `#C4D8BC` | 11.70 | 10.72 | set here (task 4: quieted by the rule; same class as `` `g ``, as in 1.1.2) |
| `` `j `` | `colMdGrey` | `#D9D4CC` | 11.99 | 10.98 | set here (task 4: quieted by the rule) |
| `` `J `` | `colMdBlue` | `#A4ADD0` | 7.97 | 7.30 | set here (task 4: quieted by the rule) |
| `` `k `` | `colaquamarine` | `#A8CFC0` | 10.40 | 9.53 | set here (task 4: quieted by the rule) |
| `` `K `` | `coldarkseagreen` | `#ABBAA9` | 8.70 | 7.97 | set here (task 4: quieted by the rule) |
| `` `l `` | `colDkLinkBlue` | `#8FABC0` | 7.37 | 6.75 | set here (task 4: quieted by the rule) |
| `` `L `` | `colLtLinkBlue` | `#A2C2D7` | 9.46 | 8.66 | set here (task 4: quieted by the rule) |
| `` `m `` | `colwheat` | `#E8DBC2` | 12.92 | 11.83 | set here (task 4: quieted by the rule) |
| `` `M `` | `coltan` | `#C6B49D` | 8.77 | 8.03 | set here (task 4: quieted by the rule) |
| `` `p `` | `collightsalmon` | `#E3B198` | 9.27 | 8.49 | set here (task 4: quieted by the rule) |
| `` `P `` | `colsalmon` | `#DD9E8E` | 7.88 | 7.22 | set here (task 4: quieted by the rule) |
| `` `R `` | `colRose` | `#E0CDDC` | 11.74 | 10.75 | set here (task 4: quieted by the rule) |
| `` `T `` | `colDkBrown` | `#A69178` | 5.85 | 5.35 | set here (task 4: quieted by the rule) |
| `` `t `` | `colLtBrown` | `#DDCAA2` | 10.99 | 10.06 | set here (task 4: quieted by the rule) |
| `` `V `` | `colBlueViolet` | `#B9A8D3` | 8.09 | 7.41 | set here (task 4: quieted by the rule) |
| `` `v `` | `coliceviolet` | `#C7CCE0` | 11.07 | 10.14 | set here (task 4: quieted by the rule) |
| `` `x `` | `colburlywood` | `#D5BD9E` | 9.77 | 8.95 | set here (task 4: quieted by the rule) |
| `` `X `` | `colbeige` | `#ECE8D3` | 14.36 | 13.15 | set here (task 4: quieted by the rule) |
| `` `y `` | `colkhaki` | `#E1D7A9` | 12.21 | 11.18 | set here (task 4: quieted by the rule) |
| `` `Y `` | `coldarkkhaki` | `#B9B182` | 8.15 | 7.46 | set here (task 4: quieted by the rule) |

That is every color code `appoencode()` knows (41 characters, 40 classes). Its other codes are not colors and keep
their meaning: `` `n `` line break, `` `0 `` end color, `` `b `` bold, `` `i `` italic, `` `h `` emphasis, `` `c ``
centered block, `` `> `` and `` `< `` floated blocks, `` `w `` the player's weapon name, a doubled backtick prints one backtick, and
`` `H `` the hotkey highlight, which the new UI draws as a key badge (below).

## Layout (approved)

**Header** (`--header`, 1px `--border` bottom, padding `--space-header-y` by `--space-side`): the banner at the left
(maintenance task 144, issue #232): the image of a green dragon around a sword and a gold ring, with "Legend
of the Green Dragon" and "Enhanced" in gold beside it, on a transparent background so it sits on the header
fill (`assets/brand/banner.webp` and `banner-2x.webp`, `--height-banner` tall, its alt text the game's name and subtitle,
and with its width and height set so the page does not shift as it loads); at the right the mail, MoTD and petition
controls (see Components, "Header controls"). Staff pages have their own frame, the staff shell: see Components, "Staff screens".

**Frame** (mockup, task 3): the page is `--ground` with `--text` in Alegreya Sans `--size-ui`. The columns sit in a
container at most `--width-container` wide, centered, with `--space-side` padding (`--space-side-phone` on a phone)
and `--space-gutter` between columns. The content column holds the page title (Cinzel 700, `--size-title`, tracking
`--tracking-title`) and below it the page in a `--panel` card (1px `--border`, `--radius-panel`, padding
`--space-card-y` by `--space-card-x`, `--space-card-phone` on a phone), set as story text (Alegreya `--size-body`,
`--leading-body`). Nav rows are 44px high with `--radius-control` and `--text` (see Components, "Navigation"). The character
panel's sections sit in `--panel` cards with `--space-panel` padding. Links are `--accent`, hover `--accent-hover`.

**Desktop**, three columns:

| Column | Width | Holds |
|---|---|---|
| Nav, left | 220 to 280px (`flex: 1 1 220px`) | Nav groups |
| Content, center | the rest (`flex: 999 1 560px`, `min-width: 0`) | The page title, then the content card with the scene banner across its top |
| Character, right | 260 to 320px (`flex: 1 1 260px`) | Portrait, HP and XP bars, stat rows, equipment, buffs |

The columns wrap when the window is too narrow for all three, and below `--breakpoint-stack` each takes the full
width, with no sideways scroll.

**Phone** (set here: below 900px the columns stack; below 600px the phone chrome takes over; Phase 5 task 8): the
columns stack content first: the page title, scene, story and forms, then the page's navs, then the character panel,
then the More section, then the footer. The order is the stylesheet's (`order` below `--breakpoint-stack`); the page's
source keeps the desktop order, nav column first, with the skip link. Below `--breakpoint-phone` the signed-in header
is the compact phone header, the navs are tiles, and a bottom tab bar (`--header`) has up to four tabs: Go, Character,
Talk, More (Jim, 2026-10-31: in-page anchors, never links to other pages; see Components, "Tab bar"). The mockup's
"Village" tab is not used: a fixed link to the village would break forced navigation in a fight, a shop or the
graveyard. Between `--breakpoint-phone` and `--breakpoint-stack` (a tablet) the same stacking order with the desktop
header, nav rows and no tab bar. The page never scrolls sideways at 320px or wider; wide tables scroll inside their
own box.

**Footer** (`--header`, 1px `--border` top, `--muted` text at `--size-small`). At the left are the original credit line
(the copyright line and license block the template's `{copyright}` tag carries, unaltered), the Credits link
(`{credits}`, see Components) and Privacy Policy (`{privacy}`, which also carries the Find other games link while the
game is listed). At the right is the version line, "Version: {source}{version}, based on Resurrection by Phoenix 2:33
LLC and Jim Lunsford", then the time to the next new day (`{newday}`, task 4) and the page generation time. In the
version line the name and the version (`Resurrection\Version::display()`) link the `sourceurl` setting, and the credit
to Resurrection is described in Components, "Attribution line".

Sizes, as tokens (column widths approved; the rest set here). CSS custom properties cannot be used inside a media
query, so the stylesheet writes the two breakpoints as literals equal to these tokens:

| Token | Value | Use |
|---|---|---|
| `--space-unit` | `4px` | Base spacing unit |
| `--width-container` | `none` | The frame's widest content: the full width of the window since maintenance task 41 (`1440px`, centered, until then) |
| `--space-side` | `32px` | Side padding of the frame, the header and the footer (mockup) |
| `--space-side-phone` | `16px` | Side padding on a phone |
| `--space-gutter` | `24px` | Gutter between columns (mockup; was 16px) |
| `--space-header-y` | `14px` | Header bar padding, top and bottom (mockup) |
| `--space-card-y` | `32px` | Content card padding, top and bottom (mockup) |
| `--space-card-x` | `36px` | Content card padding, left and right (mockup) |
| `--space-card-phone` | `20px` | Content card padding on a phone (mockup) |
| `--space-panel` | `20px` | Character panel padding (mockup; was 16px); the nav card's is 12px |
| `--space-panel-phone` | `12px` | Panel padding on a phone |
| `--radius-panel` | `12px` | Panels and cards (mockup; was 6px) |
| `--radius-control` | `8px` | Buttons, inputs, nav rows, header controls (mockup; was 4px) |
| `--radius-badge` | `5px` | Key badges (mockup; was 3px) |
| `--radius-bar` | `999px` | Bars, fully rounded (mockup) |
| `--width-nav-min` | `220px` | Nav column, narrowest |
| `--width-nav-max` | `280px` | Nav column, widest |
| `--width-character-min` | `260px` | Character column, narrowest |
| `--width-character-max` | `320px` | Character column, widest |
| `--breakpoint-stack` | `900px` | Below it the columns stack |
| `--breakpoint-phone` | `600px` | Below it the phone chrome takes over |
| `--touch-target` | `44px` | Smallest touch target, both directions |
| `--bar-height` | `8px` | HP and XP bars in the character panel (mockup; was 10px) |
| `--bar-height-fight` | `10px` | HP bars in a fight (mockup) |
| `--bar-height-compact` | `6px` | Bars in the phone's compact header |
| `--tab-height` | `52px` | A tab of the phone's bottom tab bar, the touch target's height (mockup, task 8) |
| `--nav-tile-height` | `48px` | A nav tile on a phone, at least (mockup, task 8) |
| `--key-badge-size` | `24px` | Key badge, a square (mockup; was 22px) |
| `--icon-size` | `24px` | Icon grid |
| `--icon-size-label` | `16px` | An icon beside a label in the character panel and the phone header (task 13) |
| `--scene-max-height` | `320px` | The scene banner's greatest height (maintenance task 62, my choice) |
| `--portrait-width` | `64px` | Race portrait in the character panel (Jim, task 5) |
| `--portrait-width-phone` | `44px` | Race portrait in the phone header (Jim, task 5) |
| `--portrait-width-foe` | `80px` | A foe's portrait on its fighter card, every width (mockup, task 14) |
| `--height-banner` | `88px` | The banner in the header, desktop (maintenance task 144, issue #232); at this height the small line of lettering stays readable |
| `--height-banner-phone` | `72px` | The banner below `--breakpoint-phone`; 235px wide at most, so it fits a 320px screen with its side padding (maintenance task 144) |
| `--icon-stroke` | `1.8` | Icon stroke width |
| `--focus-ring-width` | `2px` | Focus ring |
| `--focus-ring-offset` | `2px` | Its offset |

## Components (approved)

- **Header controls** (Phase 5 task 4). Mail, MoTD and petition are real links (`<a href>` to `mail.php`, `motd.php`,
  `petition.php`), written by `maillink()`, `motdlink()` and `petitionlink()` in
  `lib/pageparts.php`. Each is a 44px outlined control on the header fill: a line icon (24px grid, 1.8 stroke,
  `currentColor`; an envelope, a scroll, a question mark in a circle), its label, and a badge. Mail's badge is the
  unread count from `maillink_counts()` (none at zero); its `aria-label` and `title` are the full sentence ("Ye Olde
  Mail: 2 new, 1 old"). An unread MoTD item gives the MoTD control a dot badge and the `aria-label` "MoTD (unread)";
  the MoTD is never opened automatically. Highlighted controls (`hotmotd`) take an `--accent` outline and label. The
  badge is `--accent` with `--ground` text, `--size-small` bold, fully rounded. The link opens the page in the game's
  own window, with no `target` or window size (maintenance task 99; 1.1.2 opened a 550x300 popup window or a new tab).
  Below `--breakpoint-phone` the labels are visually hidden (they stay as the accessible names) and the three controls
  are 44px squares on one row, each badge on its corner.
- **Footer Credits link** (task 4). `{credits}`: a link to `about.php` only where following it is allowed: always for a
  visitor who is not signed in, and for a signed-in player only on a page that allows `about.php` as a nav (home,
  news), using that exact nav. Elsewhere (the village, a fight) it is left out, never a bad nav. The 1.1.2 credit line
  (`{copyright}`) is on every page regardless.
- **Next new day** (task 4). `{newday}`: "Next new day in 3h 13m", from `secondstonextgameday()`, plain text.
- **Attribution line** (Jim, 2026-10-30, task 4). "A Phoenix 2:33 LLC Project by Jim Lunsford", with "Phoenix 2:33 LLC"
  linking to https://phoenix233.com and "Jim Lunsford" to https://jimlunsford.com (plain links, `target="_blank"
  rel="noopener"`, nothing requested until clicked). Its own line (`<p class="rz-attribution">`) in the template's
  `footer` and `popupfoot`, after the 1.1.2 credit line and outside its element, so it never reads as authorship of the
  1.1.2 code; the same `--muted` color and `--size-small` size as that line. No task removes, hides,
  shrinks or weakens it (the project's own rule for its tasks; for anyone else, `NOTICE` quotes section 4(d) of the
  license, which covers credit). Since maintenance task 30 it is the credit to Resurrection, "based on Resurrection by
  Phoenix 2:33 LLC and Jim Lunsford", with "Resurrection" linking to its repository and the two names as before. It
  sits in the `footer` after the version ("Version: {source}{version}, based on ...") and in the `popupfoot` on its own
  line (`<p class="rz-attribution">LoGD: Enhanced, based on ...</p>`).
- **Character panel values** (Jim, 2026-10-30, task 4). Values are `--text`, bold, by default, not gold:
  `getcharstats()` wraps each value in `` `^ `` (`colLtYellow`), and the template's CSS, scoped to the character panel
  (`.rz-statvalue`, `.rz-statbuff`), reads that wrapper as `--text`. The bonus (`` `@ ``) and penalty (`` `$ ``) codes
  `charstats()` uses, and any other code in a value, keep their own colors. No PHP change.

- **Navigation** (Phase 5 task 6). The nav column is a `--panel` card (`navstart` and `navend` parts around `{navad}{nav}`)
  holding the nav groups. Each group has an uppercase Cinzel heading (`addnavheader()`, `--muted`, `--size-label`,
  `--tracking-nav-heading`); help text (`addnav("text", "")`) is `--muted` at `--size-small`.
  - **Rows.** Each nav is a real link, a row at least `--touch-target` (44px) tall and the full width of the card,
    `--radius-control` (8px), `--text`: the key badge, a 10px gap, then the label, which wraps. Hover and keyboard
    focus darken the row to `--ground`; focus also keeps the focus ring. Never `--raised`: the badge outline is
    3.37:1 against `--ground` and 3.05:1 against `--panel`, but would be 2.77:1 against `--raised`. The key on the
    darkened row is 8.71:1 and the label 15.66:1.
  - **Key badge.** A `--key-badge-size` (24px) square, `--radius-badge` (5px), 1px `--input-border` outline, no fill of
    its own (the nav's background shows through), the key in `--accent`, Alegreya Sans 700, `--size-small` (13px),
    shown uppercase. The badge is `aria-hidden`; the link carries `accesskey` and `aria-keyshortcuts` with the same key,
    so its accessible name is the label alone. A nav without a key keeps an empty badge space with no outline, so the
    labels line up. The label shows plain: no in-label highlight and no "(X) " prefix. `private_addnav()` decides
    the key exactly as 1.1.2 did and passes it to the `navitem` part as `{key}`. (Until task 15 a skin whose `navitem`
    part had no `{key}` got 1.1.2's in-label marking.)
  - **Hotkeys.** The page loads the static `assets/ui/keys.js`, with its key map as JSON in the script element's
    `data-rz-keys` attribute (Phase 6 task 3; `resurrection_nav_script()`). A key goes where its nav goes (the one
    action, `go`), except while typing in an input or a textarea, or with Alt or Ctrl held. A key whose nav a form on
    the page stands for (its `data-rz-nav` mark, maintenance task 45) sends that form. There is no inline script, and
    every nav works without JavaScript.
  - **No nav, no column.** A page with no nav item, heading or help text, and nothing in `{navad}` (a forest fight,
    whose actions are forms), has no nav column at all; the content takes its space. No empty card.
- **Phone header** (Phase 5 task 8). Below `--breakpoint-phone`, signed in, the header bar holds the `phonehead` part
  in place of the banner row (the stylesheet hides that row when the part is there): the race portrait
  (`phoneportrait` part, `--portrait-width-phone`, 44px), then the character's name (Cinzel 700, `--size-phone-name`
  17px, `--text`, one line, cut with an ellipsis) over the subtitle "Level 7 Elf · 14 turns · 1,247 gold" (`--muted`,
  `--size-small` 13px; the race as the panel names it), then the mail control with its badge (44px, the header's own
  `maillink()`). Under them, the HP and XP bars side by side (`phonebar` part): `--bar-height-compact` (6px) tracks,
  the label left (`--muted`) and the numbers right (`--text`, bold), `--size-small`. The numbers and fills are the
  panel's: hitpoints against the maximum, experience against `exp_for_next_level()`, at the level cap the experience
  alone over a full bar. Dead, the subtitle reads "Level 7 Elf · 6 torments · 40 favor". The first bar is Soul,
  soulpoints against level × 5 + 50, and the second is the panel's favor bar in place of XP (issue #98). Each bar's
  label has the panel's icon for it before it (task 13: hitpoints, soulpoints when dead, experience, favor when dead;
  16px, decorative). Signed out (and in a module's popup frame) the header keeps the banner, on a row of its own at
  `--height-banner-phone`, with the MoTD and Petition controls below it at the right. New
  translated texts: "%s turns", "%s gold", "%s torments", "%s favor", "HP", "Soul", "XP".
- **Nav tiles** (task 8). Below `--breakpoint-phone` the nav groups lose their card and each nav is a tile in a
  two-column grid, 8px apart: at least `--nav-tile-height` (48px) tall, `--panel` fill, 1px `--border`,
  `--radius-control` (8px), the label wrapping, no key badge (no keyboard). Group headings and help text span both
  columns. The label keeps the nav row's size.
- **More section** (task 8). After the character panel, a `--panel` card (`<section id="rz-more">`, heading "More")
  holding the MoTD and Petition for Help controls, labelled, and the Credits link where the footer's rule allows it
  (task 4: never a bad nav), each a 44px control. Hidden above `--breakpoint-phone` (the header and footer hold them
  there). Not in a module's popup frame (below, "Popups and staff screens").
- **Tab bar** (Jim, 2026-10-31, task 8). Below `--breakpoint-phone`, a bar fixed to the bottom of the window: `--header`
  fill, 1px `--border` top, the safe area (`env(safe-area-inset-bottom)`) added below it. Its tabs share the width
  equally, each `--tab-height` (52px) tall, the label `--size-small` (13px, the floor: the mockup's 12px would break it)
  Alegreya Sans 700, `--muted`; the tab whose section is in view is `--accent` (`rz-tab-current`, `aria-current`,
  marked by the static `assets/ui/tabs.js`; every tab works without it). The tabs are anchors on the page, so forced
  navigation is never broken (every page has a `<base href>` for the game's folder, so each anchor is written with the
  page's own address before the `#`, which keeps it a jump within the page; maintenance task 164):
  - **Go**: the page's navs (`#rz-nav`), only when the page shows the nav column (not in a forest fight).
  - **Character**: the character panel (`#rz-character`), only signed in.
  - **Talk**: the page's first commentary (`#rz-talk`, an empty anchor `viewcommentary()` prints before it), only when
    the page rendered commentary.
  - **More**: the More section (`#rz-more`), always.

  The page is padded at the bottom by the bar's height, its 1px border and the safe area, so the footer is never under
  the bar. No tab bar in a module's popup frame or on operator pages (not installed, database error, upgrade needed).
  The mail, MoTD and petition pages are game pages since maintenance task 99 and have it.
- **Buttons** (Phase 5 task 9). Two kinds, both `--touch-target` (44px) tall, 16px padding each side,
  `--radius-control` (8px), Alegreya Sans `--size-ui`, the focus ring:
  - **Primary**: `--accent` fill and border, `--ground` label, weight 700; hover `--accent-hover` (`rz-button-primary`,
    from `resurrection_button_class(true)` in `lib/output.php`). **At most one per form.**
  - **Secondary**, every other button: no fill, 1px `--input-border` outline, `--text` label, weight 500; hover
    `--accent` outline and `--accent-hover` label. A destructive action (preferences' Delete Character) is secondary
    with a `--damage` outline and label (`rz-button-danger`).

  Buttons side by side line up in a row 8px apart and wrap. No full-width buttons. A button drawn as a link (the
  editors' delete, `rz-link-button`) keeps the link's look. (Until task 15 a 1.1.2 skin kept 1.1.2's button markup.)
- **Primary actions** (task 9). The form's primary button is: log in; create a character; the bank's deposit, borrow
  and withdraw; the inn's room; the healer's heal (each potion's form); commentary Add; preferences Save; mail Send;
  in a fight, Fight (task 10). Every other button is secondary. Task 9 also made each weapon and armor shop item a
  primary; task 10 (Jim's review of task 9) made them links (**Buy lists**, below).
- **Inputs** (task 9). Text, password, number and email inputs and selects are `--touch-target` (44px) tall, a
  textarea at least 88px; `--panel` fill (never `--raised`), 1px `--input-border` outline (3.05:1 on `--panel`, 3.20:1
  on `--header`), `--radius-control`, `--text`, the focus ring. Placeholder text is `--muted` (7.10:1 on `--panel`).
  Checkboxes and radios are 20px, in `--accent`, inside their label, and the label is the 44px tap target.
  - **Labels.** Every control a player fills in has a real `<label for>` or sits inside its `<label>`. `showform()`
    gives each control an id (`showform_control_id()`) and its row's label a `for`; a group of choices (checklist,
    radio, bitfield) labels each choice. A label never straddles a color span: the code closes the color before the
    label and re-opens it after.
- **Tabs** (task 9). `showform()`'s sections, in the Resurrection template, are a tab list drawn by the server: one
  `<button role="tab">` per section, 44px, secondary, the chosen one `--accent` filled with `--ground` text and
  `aria-selected="true"` (the others `false` and `tabindex="-1"`), each `aria-controls` its section's table
  (`role="tabpanel"`). The static `assets/ui/showform.js` shows the list, shows only the chosen section, and moves
  between tabs with a click or Left, Right, Home and End. Without the script the list stays hidden and every section
  stays shown. The tabs wrap; no inline event handler or inline script. A player who turned tabs off (`tabconfig`)
  gets every section shown, as in 1.1.2.
- **Tables** (task 9). A table scrolls sideways inside its own box (`overflow-x: auto`) and never makes the page
  scroll; a table with a heading row, or a grid table, has a 1px `--border` edge and `--radius-control`, so the box's
  end shows. The heading row (`trhead`) is `--raised` with `--muted` labels, `--size-label` (13px), uppercase,
  `--tracking-label`, weight 700. Body rows are a quiet zebra: `trlight` `--panel`, `trdark` `--header`; text on both
  clears 4.5:1 (`--text` 14.14:1 and 14.86:1). The highlighted row (`trhilight`, the player's own) is `--panel` with a
  3px `--accent` marker on its left. Cells keep the alignment the page prints (`align='right'` number columns stay
  right). On a phone a `showform()` form stacks: each label above its control, the control full width.
- **Presentation as classes** (task 9). What 1.1.2 printed inline is a class in the Resurrection template: `` `c `` is
  `rz-center`, `` `> `` and `` `< `` are `rz-float-right` and `rz-float-left`, grid tables are `rz-grid` (1px
  `--border` lines), inline forms `rz-inline`, larger text `rz-larger` (1.25em), typed text `rz-typed`, nested lists
  `rz-indent`, the narrators' colors the color code classes (`colBlueViolet`, `colLtBlack`, `colLtWhite`,
  `colLtYellow`). `resurrection_presentation()` in `lib/output.php` is the one map from each to its class. (Until task 15 the
  map also held each entry's 1.1.2 markup for a 1.1.2 skin; `CHANGES-FROM-1.1.2.md` lists it.)
- **Character panel** (Phase 5 task 7). `charstats()` fills the rows as 1.1.2 did; the template's panel parts
  (`statheader`, `statportrait`, `statbar`, `statbarcap`, `levelready`, `equiprows`, `equiprow` and `labelicon`;
  `stattiles` and `stattile` until issue #94) render them
  through `resurrection_charpanel()`. (Until task 15 a 1.1.2 skin got `getcharstats()`'s rows, unchanged;
  `getcharstats()` stays for modules.) From the top, one
  `--panel` card (`--space-panel` padding, 16px between its parts):
  1. **Header.** The race portrait (`--portrait-width`, 64px; `alt` the race as the subtitle names it), beside the
     character's name (Cinzel 700, `--size-panel-name` 20px, `--text`, its color codes kept) and the subtitle
     "Level 7 Elf · Mystical Powers": level, race, then " · " and the specialty's name from the `specialtynames` hook
     when the player has one (`--muted`, `--size-panel-sub` 14px). A race not chosen yet (`''`, `0` or `RACE_UNKNOWN`)
     reads "Not chosen yet", with the unknown portrait. A female character's portrait is her own (maintenance task
     92, issue #106; "Art", Race portrait, below): the same image slot, size and alt text.
  2. **Bars**, below. Under the experience bar, while the player is alive, below level 15 and at the next level's
     requirement, there is one line (the `levelready` part, `rz-levelready`: `--text`, `--size-small`, bold): "You are
     ready to challenge your master at the Warrior Training." It is a link to `train.php` where the page already offers
     that nav, and plain text elsewhere. The phone header shows the same line under its bars.
  3. **Stat rows**, below: one row a stat, as the equipment rows (issue #94; two columns of tiles until then). Alive:
     Turns, Spirits, Attack, Defense, Gold, Gems.
  4. **Equipment rows**, below: Weapon, Armor, and Mount when the player has one, then any row a module added to
     "Equipment Info".

  Then, each in its own card as the 1.1.2 sections were (`stathead`, `statrow`, `statbuff`): Buffs, Companions (a row
  each, as 1.1.2 wrote them), then every row a module added to another section, or a new section, as label/value rows
  under that section's title, translated as `getcharstats()` translates them. A standard row a module changed in the
  `charstats` hook shows the module's value in its component (the bar keeps its fill); the components otherwise read
  the account. Below `--breakpoint-stack` the panel stacks after the content and the navs; below `--breakpoint-phone`
  its portrait is hidden (the phone header shows it) and its padding is `--space-panel-phone`.
  - **The dead.** Soulpoints replace hitpoints in the first bar (maximum level × 5 + 50, as 1.1.2). A favor bar
    (issue #98) takes the place of the experience bar at every level. It reads "Favor with" and the `deathoverlord`
    setting without its color codes ("Favor with Ramius"), measures the favor against the resurrection's price
    (100 unless the realm changed `resurrectionfavor`; `resurrection_resurrection_cost()`, as the graveyard's favor meter) and is full past it, in `--accent`
    (`rz-statbar-favor`), with the favor icon. The stat rows are Torments, Spirits ("DEAD"), Psyche, Spirit and Gems,
    which are 1.1.2's meanings in the same components. There is no Favor row, because the bar shows it (it was a Favor
    tile until issue #98).
  - **Buff totals** (issue #28, maintenance task 91). In the Buffs card, under the list of buffs, there is one
    label/value row for each effect the active buffs add up to. The rows use the card's existing `statrow` part, with no
    template part, class or token of their own. The label is on the left (`--muted`) and the total on the right
    (`--text`, bold, wrapping and right-aligned as any value), with a 1px `--border` line above each row, the first one
    setting the rows off from the list. A gain is in the bonus color (`` `@ ``) and a loss in the penalty color
    (`` `$ ``), and the sign is always written ("+20%", "-10%", "-2 hitpoints a round"), so no meaning rides on color
    alone. The player's own modifiers are percents (Buff attack, Buff defense, Buff damage). The enemy's (Enemy attack,
    Enemy defense, Enemy damage) are percents too, a drop being the gain. After them come Life drain and Damage shield (a
    share of the damage dealt or taken), Regeneration (hitpoints a round), Minions (count and damage a round) and
    Invulnerable ("Yes"). A total that runs out ends with its rounds in the buff list's own rounds style: "(12 rounds
    left)", or "(first ends in 5 rounds)" for several buffs. There is no row at all when no active buff adds up to
    anything (the card says "None" or lists the buffs alone). The Buffs card is the same below `--breakpoint-stack` and
    `--breakpoint-phone`: the rows are the existing ones, whose values wrap, and the phone header shows no buffs. A row's
    label keeps its natural width and its words whole (`flex: 0 0 auto`, `overflow-wrap: normal`, at most 60% of the
    row, then it wraps at spaces), and the value takes the rest (issue #146, maintenance task 102).
  - **Icons** (Phase 5 task 13). A 16px icon (`--icon-size-label`) before each standard label, 6px from it and
    centered on its line (`rz-labelicon`), through the template's `labelicon` part and `resurrection_icon_html()`, on
    the label's line at every width (until issue #94 a stat tile narrower than 110px stood its icon above the label).
    Each is decorative: `<img alt="" aria-hidden="true">` with `width` and `height` 16, since the label beside it carries
    the meaning (and is translated as before). The icon is chosen by the label's English text, color codes dropped,
    lowercased (`Art::iconName()`), so a row a module adds has none unless its label is a standard stat's (a module
    row named "Gold" gets the gold icon; "Charm", "Clan" or "Ring" none). A missing file gives no image, never a broken
    one.

    | Icon | Color | Where |
    |---|---|---|
    | `turns` | `#D9A84E` | Turns row (alive) |
    | `torments` | `#E8826A` | Torments row (dead) |
    | `spirits` | `#E3CF9A` | Spirits row (alive and dead) |
    | `attack` | `#E8826A` | Attack row (alive) |
    | `defense` | `#9AA8BF` | Defense row (alive) |
    | `psyche` | `#8FB8D9` | Psyche row (dead) |
    | `spirit` | `#E4EAF4` | Spirit row (dead) |
    | `gold` | `#D9A84E` | Gold row (alive) |
    | `favor` | `#D9A84E` | Favor bar (dead); the phone header's favor bar |
    | `gems` | `#8FB8D9` | Gems row (alive and dead) |
    | `hitpoints` | `#7FB069` | Hitpoints bar (alive); the phone header's HP bar |
    | `soulpoints` | `#E4EAF4` | Soulpoints bar (dead); the phone header's Soul bar |
    | `experience` | `#D9A84E` | Experience bar; the phone header's XP bar |
    | `weapon` | `#C4936A` | Weapon row |
    | `armor` | `#9AA8BF` | Armor row |
    | `mount` | `#C08650` | Mount row (with a mount), for a category with no icon of its own |
    | `mount-horses` | `#C08650` | Mount row, a mount of the Horses category (maintenance task 140; one `mount-<category>` icon for each category) |
    | `buffs` | `#8FB8D9` | Buffs heading |
    | `companions` | `#7FB069` | Companions heading (with companions) |
- **HP and XP bars.** Fully rounded (`--radius-bar`), `--bar-height` in the character panel and `--bar-height-fight` in
  a fight. `--track` behind, the fill in `--health` for the player and `--foe` for enemies; the two fills
  also differ in lightness (relative luminance 0.366 and 0.193), so they read apart without color. XP uses `--accent`.
  Each bar shows its numbers as text (for example "34 / 50"), so a bar never carries meaning by color alone.
  - In the character panel (task 7) each bar has its label left (`--muted`) and "current / max" right (`--text`,
    Alegreya Sans 700, lining figures) above the track, 6px apart. Hitpoints (soulpoints when dead) against the
    maximum; experience against `exp_for_next_level()` for the player's level and dragon kills. The numbers are the
    stored ones (hitpoints rounded, as `charstats()` rounds them); the fill is their ratio, one decimal, never below 0%
    and never above 100%: hitpoints above the maximum (buffs, healing) and experience past the next level (before
    training) print as they are over a full bar. A temporary stat's note (`check_temp_stat()`) follows the numbers in
    its codes' colors.
  - **The level cap.** At level 15 no level follows, so the experience bar is full and shows the experience alone, with
    a caption under the track (`--muted`, `--size-small`): "Seek Out the Green Dragon" (the forest's nav) while the
    player is alive and has not sought the dragon today, otherwise "None in the land are mightier than you!" (what
    `train.php` says on reaching level 15). 1.1.2 showed only the experience number, at every level.
- **Stat rows** (issue #94). The stats are rows in the equipment rows' parts and style (below): the icon and label
  left, the value right, lining figures. Attack and defense show the stored value with the buffs' difference beside
  it in the bonus (`` `@ ``) or penalty (`` `$ ``) color, and a temporary stat's note in its colors, as `charstats()`
  writes them. Spirits is a word ("Normal", "DEAD"). Until issue #94 they were `--raised` tiles in two columns, an
  uppercase Cinzel label over an 18px value.
- **Equipment rows.** An icon, the item name, and its value (attack or defense), one row each: weapon, armor, mount.
  Task 7: the label left (`--muted`), the item's name right (`--text`, bold, its color codes kept), 8px padding, a 1px
  `--track` line between rows. Task 13: the icon before the label (Character panel, Icons). The stat rows are a list
  of their own, above the equipment's, 16px apart (the card's gap). Since maintenance task 140 (issue #216) the Mount
  row's icon is its category's: `mount-horses` for Horses and the plain `mount` icon for any other category. It has the
  same size (16px) and style as every other row's and goes through the same `labelicon` part ("Mount art", below). The
  mount's portrait is on the stables' Examine page, not in the panel.
- **Fighter cards** (Phase 5 task 10, `lib/battle_view.php`). At the top of every fight that runs `lib/battle.php` (the
  forest, PvP, graveyard torments, training masters, the Green Dragon, module fights), a grid of cards, 16px apart,
  each at least 220px wide (one column on a phone): the player first, then each foe in the fight's order. A card is
  `--header` with a 1px `--border` edge, `--radius-control`, 16px padding. The name is Cinzel 700 `--size-heading`
  (`--text` for the player, `--damage` for a foe), plain text (color codes dropped); under it, `--muted`
  `--size-small`, "Level N" (`battle` namespace, "Level %s"), and for a foe " · " and the weapon in italics (`--text`).
  Then the hitpoints: the label left (`--muted`; "HP", or "Soul" for a dead player and their torment, `common`) and
  "current / max" right (`--text`, 700, lining figures), over a `--bar-height-fight` (10px) `--track` bar filled
  `--health` (the player) or `--foe` (a foe); the fill is current ÷ max, one decimal, held between 0% and 100%. A foe's
  card has a 1px `--foe` border.
  - **The foe's maximum.** Recorded when the fight starts as `creaturemaxhealth` (forest and Green Dragon, since task
    10), or the route's own record (`trainingmaxhp` for a master, `pvpmaxhp` for a PvP victim), or for a graveyard
    torment the value 1.1.2 always gave it (level × 5 + 50). When none is known (a fight stored before task 10, a foe
    a script added during the fight), the card shows the number with no bar (`rz-fighterbar-nobar`). A module's
    `hidehitpoints` shows "???" with no bar.
  - **The fallen and the target.** A dead foe's card reads "0 / max · DEAD" ("DEFEATED" in the graveyard) in
    `--muted`, its bar empty. With more than one foe, the target's card has a 3px `--accent` marker on its left and a
    "Target" label (`battle` namespace) after its name.
  - **Foe portraits** (Phase 5 task 14). A foe's card opens with its portrait (the `fighterportrait` part, an
    `<img>`), `--portrait-width-foe` (80px) wide at every width, its height from the file's 200x240, beside the name
    and the level line, 14px apart, centered on them; the hitpoints follow under both. The alt text is the foe's name as
    the card shows it (color codes dropped, no "Target" mark). The player's card has no portrait (the character panel
    shows the race portrait). Which portrait: Art, "Foe portraits" below.
- **Battle action bar** (task 10). Under the cards: Fight (the one primary) and Run (secondary) in a row, 8px apart;
  then each group of secondary buttons under a small uppercase Cinzel heading in `--muted`: "Automatic Fighting" (5
  rounds, 10 rounds, until the end, where the settings offer them), "Special Abilities" (the specialty's skills, with
  "N uses left" under the heading, `battle` namespace "%s uses left"), and a superuser's actions. The headings are
  `fightnav()`'s, in its `fightnav` namespace. Each button is the route's own form, with the same name, field, action
  token and target as before; only its place and class are new. A fight that has no Run (training) shows Fight alone.
  A module fight that uses `fightnav()` keeps its links in the nav column and gets the cards, log and result.
- **Battle log** (task 10). Under the actions, after a 1px `--border` line: the lines `lib/battle.php` prints before its
  first round ("You have encountered … which lunges at you with …!" first, then a surprise attack or a skill's text),
  each its own row; then an ordered list, one item per round fought in this request, with no label (Jim, task 10
  fix: no "Round N"), each line of the round in its own row, in the colors its codes give. A quiet divider, a 1px
  `--border` line with 10px above and below, separates one round from the next; the first round has none. Fight is
  one round, "For 5 Rounds" up to five items, drawn the same way. A round that printed nothing shows no item. A
  fight that the player's health floor stopped (Preferences, "Stop automatic fighting when my health falls below";
  maintenance task 90) ends its last item with one more line, "You stop fighting: your health fell below N percent of
  your hit points, the limit you set in your preferences. Fight on or run?", and the page offers the fight's actions
  as after any round. A run of three or more ordinary rounds (only plain hits, misses and ripostes; never the last
  round, the blow that ends the fight, or a round with a power move, a buff, a companion, experience or a module's
  line) is one folded item (maintenance task 93, issue #34). It is a `details` element, closed, with the same divider
  and padding as a round, and its summary is a wrapping row at least 44px tall: "N rounds: you dealt X damage and took
  Y damage." and, muted and dotted-underlined, "Show each round" (hidden once open). Open, it lists the rounds as
  ordinary round items under a 2px `--border` rule. One round is never folded. Preferences, "Fold runs of ordinary
  fight rounds into one summary line", turns it off.
  1.1.2's "~ ~ ~ Fight ~ ~ ~" divider, "Next round:" and "End of Round:" (with its hitpoint list) are left out: the
  page title, the cards and the dividers say them. The list's name for assistive technology is "Battle log".
- **Battle result** (task 10). What the fight printed after its last round, when it ended: a `--header` box with a 1px
  `--border` edge and `--radius-control`, headed "Victory" (`--accent`, with a 3px `--accent` marker) or "Defeat"
  (`--damage`, with a `--damage` marker), each line a row: the creature's last words, "You have slain …", the gold,
  experience and gems, the flawless bonus, or the death text and what it cost. Lines printed after the rounds of a
  fight that goes on sit in the same box without a heading. What a route prints after the fight (the graveyard's page,
  the Dragon's epilogue) follows the battle screen as ordinary content. What a page printed before the fight ("You
  failed to flee") stays above the cards.
- **Commentary** (task 10, `lib/commentary.php`). The comments are a list (`rz-comments`), one item per comment with a
  1px `--border` line between: the moderator's Del button first when the viewer may delete, then the time stamp (when
  the player shows them), the new-comment marker, the author's name in Cinzel 700 in its colors with the clan tag before
  it, then "says," and the quoted text, or the emote (`:`, `::`, `/me`), exactly as 1.1.2 wrote them, in their colors.
  The `viewcommentary` module hook still gets and may change each line. The moderation screen (`staff/moderate.php`, all
  sections) keeps 1.1.2's lines until task 11. The talk form: its label (the page's message, for example "Speak" in the
  village) on its own line, then the 44px input and Add (primary) in a row that wraps. 1.1.2's draft-saving script is
  gone (`CHANGES-FROM-1.1.2.md`).
- **Commentary pager** (task 10). "<< First Unseen", "< Previous", "Refresh", "Next >", "Last Page >>" as a row of
  44px secondary buttons, 8px apart, wrapping; each an `<a class="button">` with 1.1.2's link, key and target. A page
  that does not exist is the same label as a `<span>` with `aria-disabled="true"`, `--muted` with a `--border`
  outline. The row is a `<nav>` named "Comment pages". None is primary (Add is the page's primary).
- **Buy lists** (task 10, Jim's review of task 9). In the weapon and armor shops an item the player can afford is its
  buy form's button drawn as a link: `--accent` text, weight 700, no fill or outline (`rz-shop-link`); its tap area is
  the whole table row, at least `--touch-target` (44px) tall, and the row darkens to `--ground` on hover. The form,
  its action token and target are unchanged. An item the player cannot afford is plain text, as before. No primary on
  the page. The stables' and mercenary camp's lists, and the healer's potions, are navs or one form each, not buy
  tables, and are unchanged. At the stables (maintenance task 139, issue #217) a module's refusal of a purchase is
  one paragraph of text on the stables page, where the "no such beastie" and "too little gold" lines are. The page's
  own navigation sits under it, and there is no form. A category's heading in the list appears only above a mount that
  is listed.
- **Upgrade marks** (maintenance task 60, issue #24). In the same lists, an item better than the player's own (more
  damage or defense) has a small badge after its name (`rz-badge rz-shop-mark`). It reads "Upgrade", filled `--accent`
  with `--ground` text, when the carried gold plus the trade-in buys the item now. It reads "Upgrade: N gold from the
  bank", outlined in `--input-border` with `--text` (`rz-shop-mark-bank`), when the item needs that much of the bank's
  gold. And it reads "Upgrade: N gold short", quieter, with a dashed `--input-border` outline and `--muted` text
  (`rz-shop-mark-short`, maintenance task 63, issue #25), when all the player's gold (carried, banked and the trade-in)
  is still N short. The badge stays on one line and wraps below the name on a narrow screen. Other items have none.
- **Ironman mark** (maintenance task 151, issue #41). A character that is an Ironman has a small badge after its name in
  the warrior list, the Hall of Fame tables and the Dragon kill chronicle (`rz-badge rz-ironman-mark`). It says
  "Ironman" in words, never in a colour alone: transparent, a 1px `--accent` outline, `--text` and weight 500, on one
  line, with a hover title that says what it means. The Preferences section and the new-character question are plain
  frames in `--input-border` with the control radius and the UI font (`rz-ironman-section`, `rz-ironman-choice`), their
  radio choices are labels with the 44px tap target, and the Hall of Fame's Ironman page uses the ordinary tables. On the
  sign-up page, where players choose, Ironman is one check box in its own label ("Play as an Ironman") with a help line
  beside it (`rz-form-help`); where every character is one, the page says so in a plain help line instead.
- **PvP target list** (maintenance task 155, issue #38). The list of players to attack, in the fields and upstairs at the
  inn, is the table it always was, with the same Bio and Attack links, and now reaches two levels either way. The players
  attacked a moment ago and the players carrying almost no gold are left out unless the player asks. A line under the
  table says how many are hidden ("2 more are hidden."), and a navigation section, "Who is listed", offers one plain
  link for each choice, with the count in its words ("Show those attacked too recently (2)", "Hide those with almost no
  gold"); where a module adds a column, its own links follow ("Bounties only", "Biggest bounty first" for Dag Durnick's).
  A link for a kind of player is offered only while someone in the place is of that kind or the kind is already shown,
  and each is the same page with a short query that nothing stores. A module's column is one more column of whole
  numbers, with the module's own heading, empty for a player with none. The page never prints another player's gold, and
  every choice is in words, so no color is needed.
- **Get ready** (maintenance task 95, issue #33). The village's gate section links "Get Ready for the Forest"
  (`getready.php`, the village scene). The page is one game page: a line of what the player carries, a form with the
  healer's choice ("Heal to full: N hit points back for N gold") and the bank's ("Deposit the gold you carry", or "Pay
  off your debt with the gold you carry", and "Gold to keep in hand:" with a 44px number input), and one primary
  button "Get ready". Each choice is a checkbox inside its label (the 44px tap target, with no color inside the
  label), checked by default when it can be done. A choice that cannot be done (full hit points, too little gold, no
  gold) is a line of text, not a disabled control. Under the form, the shops' table (the shops' own table classes,
  "Weapon" and "Armor" with their damage or defense and cost) lists the shops' better items with the upgrade marks
  above. The page has no buy button: the shops, the healer and the bank are navigation links.
- **Fights-left warning** (maintenance task 64, issue #27). In the last hour before the new day, while the player still
  has forest fights left, the village and the forest show a note above their description (`rz-fights-warning`,
  `role="status"`): "You still have N forest fights left. The new day begins in 0h 42m, and fights left then are lost."
  It has a 1px `--accent` frame, `--radius-control` corners, `--font-ui` and 8px 12px padding. Otherwise nothing is
  shown.
- **Favor meter** (maintenance task 65, issue #26). While dead, the graveyard, the Mausoleum and Ramius's answer show
  the favor with the overlord of death ("Favor with Ramius: 30"), a 6px bar toward the resurrection's price (100 by default) in `--accent`
  on `--raised` (as the poll bars), and a list of the favor actions. Each action is a row with a `--border` rule above
  it: the action, its cost in `--muted`, and on the right "Enough favor" in `--health` (weight 500), "N more needed" or
  "Not needed" (restoring a full soul) in `--muted` (`rz-favor`, `rz-favor-bar`, `rz-favor-costs`).
- **Death summary** (maintenance task 94, issue #29). The summary is one frame (`rz-death`, a `role="region"` named by
  its heading; `--border`, the control radius, the UI font, at most 480px wide) holding a bold heading ("You died",
  "While you were away, you were killed" or "Your last death") and a list of labelled facts, each on a row with a
  `--border` rule above it: the label in `--muted` (11em), the value beside it, wrapping under it on a phone. The facts
  are Killed by (or Cause), Where, When, Gold lost, Gems lost (only if any), Experience lost, Buffs ended ("None" when
  none) and Buffs that last through the new day (only if any). The label carries every fact, so no color is needed. The
  summary shows on the death page after the death text, in the Land of the Shades while the player is dead (a player
  killed while away is dead when they sign in) and once on the village page after the new day (`rz-death`,
  `rz-death-title`, `rz-death-facts`, `rz-death-fact`).
- **Dragon chronicle** (maintenance task 97, issue #43). On a character's bio, under "Dragon Kills", there is one frame
  (`rz-chronicle`, a `role="region"` named by its title; `--border`, the control radius, the UI font, at most 480px
  wide) with a bold title ("Dragon chronicle") and, for each kill (newest first, at most 10), a title line ("Dragon
  kill 3") over a list of labelled facts. The facts are Date, Game date, Game days, Forest fights, Deaths, Biggest hit
  and Gold gained, and for a partial run a Record line that says in words that the counts began after the first game
  day. Each fact is a row with the label in `--muted` (9em) and the value beside it, wrapping under it on a phone. A last line in
  `--muted` ("Showing the latest 10 of 14 dragon kills.") appears when there are more. The label carries every fact, so
  no color is needed (`rz-chronicle`, `rz-chronicle-title`, `rz-chronicle-kill`, `rz-chronicle-kill-title`,
  `rz-chronicle-facts`, `rz-chronicle-fact`, `rz-chronicle-more`). The Hall of Fame's "Dragon Kill Chronicle" is the
  ranking table of the other lists (`rz-fit`): Rank, Name, Days, Fights, Deaths, Best Hit, Gold and Record ("Full" or
  "Partial"), with a note under it saying what each column is.
- **Last choice** (maintenance task 108, issue #37). After a Dragon kill the new day's race page and specialty page list
  the race and the specialty the character had first. Above the choices a line in the page's text says it ("Last time
  you chose Troll, so that choice is listed first. It is still yours to make."), and the choice's own form ends, after
  its button, in the words "Your last choice" (`rz-remembered`: `--muted`, the small size, 8px from the button, normal
  weight, wrapping below the button on a narrow screen). The words carry the fact, so no color or position alone does.
  Every choice keeps its own button and form; nothing is preselected. A choice whose module is off is not on the page
  and nothing is said. Preferences, "Offer my last race and specialty first after a Dragon kill" (a yes/no, Yes by
  default, with a help line under its label), turns it off.
- **Dag's bounty board and collection** (maintenance task 113, issue #40). The board (`runmodule.php?module=dag&op=board`)
  is four tables, Most wanted, Most notorious, Inn attackers and Gold hoarders, each with its title as the table's
  `caption`, header cells (`th scope="col"`: Rank, Name and the measure) and the phone-fitting grid of the Wanted List
  (`rz-grid rz-fit`). Every cell is text; the Gold hoarders' measure is a band in words ("over 10,000 gold"), never an
  amount. A section with nobody is a one-cell table with a line that says so. The collection page ("Collect your
  bounties") is the same kind of table (Target, Gold) under "Bounties you won", then one form whose button says the
  total ("Collect 500 gold"). A repeated form is the game's framed refusal. The nav choices "Collect your bounties"
  (only while something waits) and "The bounty board" (while the setting is on) are in Dag's Bounties group.
- **The contract board** (maintenance task 115, issue #39). The village's Info group has "Contract Board" (with
  "(N to collect)" in its text while contracts wait), and the page (`runmodule.php?module=contracts`) is one table in
  the phone-fitting grid (`rz-grid rz-fit`) with the caption "Today's contracts" and the header cells (`th scope="col"`)
  Contract, Progress and Status. A row says the contract in a sentence, its progress as "2 of 5" and its state in words,
  Not done yet, Done or Collected. A color repeats the word and never replaces it. A finished contract that is not yet
  collected has a Collect button under its state, in a form of its own (a POST with a one-use token for that
  contract), whose accessible name is "Collect the reward for: " and the contract. The lines under the table say what
  a contract pays at the player's level, the bonus gem and whether today's is paid, and that what is not collected is
  lost at the next new day. A refused form is the game's framed refusal with the way back to the board.
- **The dragon's cave** (maintenance task 109, issue #158). The Green Dragon's cave screen, after its text ("What do you
  do?"), has one row (`rz-forest-cave`, the searches' row: wrapping, 0.5rem apart) of its two choices: "Enter the cave",
  the primary button (a link to the cave's page), and "Run away like a baby", the secondary one (the inn's flight, a
  form). The forest's searches are not on this screen, as buttons or menu entries. The menu holds the two choices, The
  Forest and Return to the village. The labels carry the choice, not color.
- **Catch-up links** (maintenance task 66, issue #30). While something is new, the village shows under the fights
  warning a framed list (`--border`, the control radius, the UI font, no bullets) with up to two lines: "You have N new
  messages." with "Read the oldest new one" (opens that message's mail page), and "N new posts here." with "Jump to
  the oldest new one" (the talk's page holding it, scrolled to the anchor on that post). Each link is 44px tall,
  weight 500 (`rz-catchup`, `rz-catchup-link`). The inbox starts with the button "Read New Mail (N)" (a secondary
  button: the inbox keeps no primary action), and a message's pager adds "Next New Message" (`rz-mail-catchup`,
  `rz-mail-catchup-link`, `rz-mail-next-new`).
- **Privacy Policy** (maintenance task 67, issue #18). The footer's credit line ends with "Privacy Policy" after
  Credits (12px apart; a full tap target on a phone, as Credits), in every page's footer and a module's popup footer
  (`rz-privacy-link`). The policy is the text at a reading width of 46rem in the story font, its headings in the
  display font (24px above, none above the first) and its lists indented (`rz-privacy`). A signed-in player sees it as
  a game page (`privacy.php`) in the middle column, with "Return to the game". A visitor sees it on the login page
  (`home.php?op=privacy`) in place of the welcome: the headline "Privacy Policy", the text with its headings at
  1.25em, and "Back to the welcome" (`rz-privacy-back`), beside the sign-in card. The editor on Game, Privacy policy
  lists the placeholders as the web maintenance status is (one column on a phone). Below them comes the text, in a box
  the content's full width and at least 24 lines tall, under its label. "Save the policy" is the page's primary button
  and "Restore the default text" a secondary one (`rz-privacy-form`, `rz-privacy-placeholders`).
- **Game List** (maintenance task 137, issue #163). While the game is listed, the footer's credit line ends with "Find
  other games" after Privacy Policy, 12px apart and a full tap target on a phone (`rz-gamelist-link`), in every page's
  footer and a module's popup footer. It opens the list's page for this engine in a new tab. The staff page on Game,
  Game list is a status list like web maintenance's (Status, Game address, Listing address, Last request to the list),
  then one form (`rz-gamelist-form`): "List this game", the description in a box of five rows (at most 500 characters),
  "Show the number of players" and "Show the number of active players" as two separate check boxes, the list's address
  and "Save" as the primary button. Each field has its label and a help line tied to it. Below the form, while the
  listing is on, there is a second small form with "Register again" as a secondary button, then "Join and leave by
  hand" with its two links and, while listed, the listing as it is published in a box that scrolls inside itself
  (`rz-gamelist-json`). A refused value shows its reason above the field as an alert, with the field marked invalid,
  and the result of a request is a status line. The fields take the page's full width on a phone, and the page never
  scrolls sideways at 320px.
- **Maintenance mode** (maintenance task 148, issue #230). The staff page on Game, Maintenance mode says in bold whether
  the game is open or closed, explains in two short paragraphs what closing does and what keeps running, and has one
  form (`rz-maintenance-form`): a one-line message under its label with its help line tied to it, then the buttons the
  state needs ("Close the game" as the primary button while the game is open; "Open the game" as the primary button
  and "Save the message" as a secondary one while it is closed). A refused value is an alert above the form with the
  field marked invalid. While the game is closed, every page and pop-up a staff member who gets through opens begins
  with a one-line reminder band (`rz-closed-notice`, a status region, the accent border). The Down for Maintenance page a
  player sees shows the message under "From the staff:" and a "Try again" link. A visitor on the home page sees its
  normal layout instead: the headline "Down for Maintenance", the explanation and the message in the intro's place, and,
  at the top of the sign-in card, one small line in the muted colour (`rz-closed-signin-note`) that says only staff can
  sign in, which the form names as its description (`aria-describedby`). The card's fields and button are the ordinary
  working controls, with no disabled state, and "New here?" is replaced by a short sentence with no button. All of it
  fits 320px without scrolling sideways.

### One template (Phase 5 task 15)

`templates/resurrection.htm` is the game's only template (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). The 18 1.1.2 skins
and skin selection are removed: `prepare_template()` and `loadtemplate()` load this file and no other; the template
cookie is neither read nor set, so an old one is ignored; there is no skin chooser on the home page or in Preferences;
the `defaultskin` and `homeskinselect` settings and the `theme` field type are gone, and stored rows on an older
install are ignored. Every component in this spec is drawn on every page; no code path keeps 1.1.2's markup for a
template without a part. The required tags, the copyright tag enforcement and its XOR check, the license block and the
attribution line are as before: a template without `{copyright}` is still refused.

### Popups and staff screens (Phase 5 task 11)

Mail, petition (with its F.A.Q.) and the MoTD were popup windows. Since maintenance task 99 (issue #97,
`lib/inline_pages.php`) they are pages of the game, in its frame (the columns, the character panel, the phone's tabs),
with the way back after their content: "Return to the game" and "Return to the Village", "Return to the Forest" or
"Return to the Shades" (a visitor: "Login Page"), each a navigation link (`docs/MAINT99-20261215.md`). The Translator
Tool and "View last page hit" (`staff/user.php?op=lastpage`) are staff pages: the tool in the staff frame without the
shell's side navigation, the other in the shell, each with its way back. Nothing in the game opens a window. The only
pop-up left is a module's own page that still draws itself with `popup_header()`. That page gets the `popuphead` and
`popupfoot` parts, with the 1.1.2 credit line (`{copyright}`) and the attribution line, and no scene, nav column,
character panel, More section or tab bar. Staff pages render in the staff shell since maintenance task 13 (below,
"Staff screens").

The F.A.Q.'s contents page also links a page of the questions the active modules add (`petition.php?op=faqmodules`,
maintenance task 121), but only while there are any. It is text in the game's frame like the built-in F.A.Q. pages,
with "Return to Contents" above and below and one centered bold heading for each of the game's groups (Game play,
Places, Money and items, Modules) in that order. Under each heading come the group's questions, each numbered from 1
with the question in yellow and the answer in green. The page has no table and no control, so it fits a 390-pixel
screen, and the number and the heading say what the color says. Since maintenance task 125 (issue #189) every page of
questions starts with a table of contents, "Questions on this page", with a line for each group's name and a link line
for each question ("1. The question") that jumps to the question on the same page. A module with many questions has a
page of its own in the same look, `petition.php?op=faqmodules&module=<name>`, with its title as a heading above the
table. The contents page links it by its title under the link to the shared page, which shows only while a module is
left on it. A name that is no such page shows "There is no such page of questions." in the same frame.

### Staff screens (Maintenance task 13)

Every page only staff can open renders in the staff shell (`lib/staff_shell.php`; `MAINT13-20261202.md`, with the map of
every staff page to its entry): the Grotto's pages, Game Settings with Account mail and Web maintenance, and the
modules' admin pages. It is the survey's direction B (`MAINT8A-20261201.md`, mockup B). The shell is not a second
template: it is `templates/resurrection.htm`, its `header` and `footer` parts checked by `prepare_template()` and
replaced by the safe frame exactly as a player page's are, with the parts below filled in.

- **Which pages.** A page is in the shell when it calls `superusernav()` for a signed-in account with a flag that gives
  the Grotto (any flag outside `SU_DOESNT_GIVE_GROTTO`, as `superusernav()` and the village decide it). Every staff page
  calls it, so it is the one switch. A player never sees the shell: a player a module lets open its editor (the drink
  editor's `canedit` preference) gets the player frame and `superusernav()`'s Return to the Mundane, as before. A
  module's popup frame never uses it.
- **The game pages' Superuser section** (maintenance task 87, `lib/staff_gamenav.php`). A staff member's way into the
  staff pages from the game: `page_footer()` adds a "Superuser" navigation section to every ordinary game page, with
  Moderation (`SU_EDIT_COMMENTS`), Staff home (any flag that gives the Grotto, shown in bold) and New Day
  (`SU_INFINITE_DAYS`), each through `addnav()` so it is an allowed nav with a hotkey no other link of the page has
  taken. It is not on staff pages (the shell has its own navigation), a module's popup frame, operator pages, fights,
  or forced choices (an event in progress, the new day's questions, a refusal page with its one way out).
- **Header.** The game's header: the banner, then a **Staff** mark (`staffmark` part, `.rz-staffmark`: `--accent`
  fill, `--ground` text, Cinzel bold at `--size-label`, caps, `--radius-badge`), then the Mail control. No race
  portrait, no MoTD or Petition for Help control, no petition badges (Petitions in the navigation says how many wait,
  in words), no phone header and no tab bar. The body has the class `rz-staff`.
- **Side navigation.** In place of the nav column, `staffnavstart` and `staffnavend` around the entries: a `details`
  element (`.rz-staffmenu`) whose `summary` is the **Menu** control (`.rz-staffmenu-toggle`, 44px tall) and whose
  content is `<nav class="rz-staffnav" aria-label="Staff">`, a `--panel` card. The entries, in this order, each only
  where the account's flags allow it:
  - **Staff home** (`staff/superuser.php`), alone at the top;
  - **Players:** Accounts, Bans, Petitions ("Petitions, 3 waiting": the unhandled petitions, in words), Moderation,
    Contributor points, Bios, Message of the day (the MoTD page of the game, as the header's MoTD control opens it);
  - **World:** Creatures, Masters, Weapons, Armor, Loot (only where `looteditor.php` exists), Mounts, Companions,
    Titles, Taunts, Nasty words, then **Module editors**: one entry for each link a module adds in the `superuser` hook,
    named as the module named it;
  - **Game:** Settings, Modules, Web maintenance, Account mail, Privacy policy, Game list, Maintenance mode, Untranslated texts, Reset
    game (only for a top administrator, `SU_MEGAUSER`; maintenance task 117);
  - **Records:** Game log, Stats, Referring sites, Moderation audit;
  - **Back to the game** (`village.php`), last, set apart by a 1px `--border` line and outlined.

  A section the account has no entry in has no heading. Section headings are `h2.rz-staffnav-head` (Cinzel bold,
  `--size-label`, caps, `--muted`); Module editors is `h3.rz-staffnav-sub`. Each entry is a nav row (the `navitem`
  part, 44px, the key badge and the label), and a page's title is its entry's label. The current page's entry has
  `aria-current="page"`: the row's `--ground` hover fill, a 3px `--accent` bar at its start and bold text.
- **Keys and forced navigation.** Each entry is offered through `private_addnav()`, so every page in the shell allows
  every entry it shows, and nothing else changes in what a page allows. Each entry keeps the key the Grotto gave its
  link at `b2780d0` for the same flags; the entries the Grotto did not have take keys after them, and Staff home takes
  G (the key of Return to the Grotto, which it replaces) where it is free. An entry has the same key on every staff
  page (maintenance task 100, issue #142): the menu's keys are held before the page's own links are built, so a page's
  link that asks for one takes the next free key of its label, or none, and no two links on a page share a key.
  `superusernav()`'s Return to the Grotto and Return to the Mundane fold into Staff home and Back to the game at
  the same addresses; a module that handles the `mundanenav` hook replaces Back to the game as it replaced Return to
  the Mundane.
- **This page.** The page's own links (its `addnav()` links, with their keys and section headings) go in the `pagenav`
  part above the content card: `<nav class="rz-pagenav">` labelled by its `h2` "This page", a `--panel` card holding
  the links as outlined chips in a wrapping row, each section's heading in `--size-small` above its links. A page with
  no links of its own has no panel. A template without the `{pagenav}` tag shows them after the navigation's entries.
- **Desktop (above 900px).** The navigation is the left column, `--width-nav-min` to `--width-nav-max` wide, always
  shown: the Menu control is hidden and the `details` element's content shows while it is closed (`::details-content`,
  in a browser that has it; one that lacks it shows the Menu control, which opens the navigation, at every width). The
  content fills the rest; there is no character column.
- **Below 900px and on a phone.** The navigation is the Menu at the top, full width, above the page title. It is closed
  on every page and opens with a tap, with no script; open, it shows every entry. Below 600px the header is one row
  under the banner (the Staff mark, the Mail control), the open Menu's entries are full-width
  rows `--nav-tile-height` tall, and This page's links are tiles in two columns. Nothing is wider than the screen at
  390px (`tests/browser/staff_shell.py`, a local check with a browser).
- **Footer.** The game's own footer, made by the same code as a player page's: the 1.1.2 credit line and license block
  (`{copyright}`), the version line with its source link and the credit to Resurrection ("Version: {source}{version},
  based on ...", maintenance tasks 28 to 30), the next new day and the page time. A template that fails a check gives
  the safe frame on staff pages too (`src/Ui/SafeFrame.php`, which carries the shell's parts), with the same notice to
  staff and the error log. A template made before the shell (no
  staff parts, no `{bodyclass}`, `{staffmark}` or `{pagenav}`) still passes the checks and gets the safe frame's staff
  parts.
- **Skip link.** The same "Skip to content" link as every page, to `#rz-content`, before the navigation.

### Staff home (Maintenance task 14)

Staff home (`staff/superuser.php`, `lib/staff_home.php`; `MAINT14-20261203.md`) is a dashboard in the staff shell,
mockup B's `index.html`: what needs attention on the server, in place of 1.1.2's Grotto flavour text. Every part shows
only to staff whose flags open the page it comes from, and a part with nothing to show has no heading.

- **Order.** The page title "Staff home"; This page with one link, **Staff chat** (no key); the update notice, as
  before (`.rz-update-notice`); then `.rz-staffhome`: a lead line ("What needs attention on this server.", `--muted`),
  **Server health**, and then **Waiting for staff** and **Recent changes** side by side. Each section heading is an
  `h2.rz-staffhome-head` (Cinzel bold, `--size-heading`).
- **Health tiles** (`ul.rz-tiles`, the Settings flag): Daily maintenance, Account mail, Update check, Sign-ups, a
  grid of `--ground` cards with a 1px `--border` (`li.rz-tile`), at least 200px each, as many to a row as fit. A tile
  has its name (`h3.rz-tile-title`, Cinzel caps, `--size-label`, `--muted`), its state in words (`.rz-tile-state`,
  `--size-tile-value`, bold: `--health` when all is well, `--damage` when it needs attention, `--text` when it is off),
  a line or two saying why (`.rz-tile-line`, `--size-small`, `--muted`), and the link to where it is fixed, named for
  that page ("Open Web maintenance"). A tile that needs attention also says **Needs attention** above its state
  (`.rz-tile-flag`, `--damage` caps) and has a `--damage` border, so its state is never told by colour alone.
- **Waiting for staff** (`ul.rz-queue` in a `--ground` card): one row a count, each row a link to its page, at least
  `--touch-target` tall: the name (underlined in `--accent`) and a detail line (`--size-small`, `--muted`) at the
  start, the number (`--size-tile-value`, bold, `--accent`) at the end. Petitions waiting and in progress (the
  Petitions flag), Bans ending in the next 7 days (the Accounts flag), Comments today (the Moderation flag).
- **Recent changes** (the Settings flag): the game log's last ten lines, newest first (`ol.rz-recent`): the
  time (`--muted`), the category as an outlined badge, the line as text (colour codes taken out, everything escaped)
  and who made it, in `--size-small`; then "Open the Game log".
- **Links.** Each tile link and "Open the Game log" is at least `--touch-target` tall. Every link is offered with
  `addnav('', ...)`, so each opens its page through the game's navigation check.
- **Nothing to show.** An account whose flags open none of these pages sees one `--muted` line saying so; the
  navigation lists the pages it can open.
- **One of the two.** Staff who see only Waiting for staff (a comment moderator) get it across the width.
- **Below 900px.** Waiting for staff and Recent changes stack. **At 390px** the tiles are one column and nothing is
  wider than the screen (checked in a browser, `MAINT14-20261203.md`).

**Staff chat** (`staff/superuser.php?op=chat`) is the Grotto's flavour text and its chat (the `superuser` section,
posted as before), on its own page in the shell, titled "Staff chat", with Staff home marked in the navigation.

**This page's disclosure.** A page can put a run of its link sections in one disclosure (`resurrection_nav_disclose()`,
`lib/output.php`): a `details` element (`.rz-navmore`), closed, after the page's other links, whose `summary`
(`.rz-navmore-summary`, an outlined control `--touch-target` tall with a chevron) names it and counts its links, and
which opens with no script. Inside, the sections keep their headings, links and keys. Settings uses it for the modules'
settings, "Module settings (N)", and since maintenance task 17 so do Web maintenance, Account mail and every module's
settings page, after the same three links (Standard settings, Web maintenance, Account mail): it is the one list of the
module settings, which Settings' body no longer repeats. Below 600px it spans the panel and its links are tiles in two
columns.

### Staff screens: the players' pages (Maintenance task 15)

The Players section's pages (`MAINT15-20261203.md`), each in the staff shell, each list an admin table (above, "Admin
tables"). Every address, op, field name, token and flag check is as before; the old links (`sort=`, `duration=`,
`page=`, `area=`) still work.

- **Accounts** (`staff/user.php`). The search box is on the list only (`form.rz-admin-search`, `role="search"`): its
  label, "Find accounts by name, login, account ID, email, IP or browser ID", beside or above the box and never over it,
  the box and Search in one row (full width on a phone). An account's other pages (edit, ban, debug log) have a "Back to
  Accounts" link in its place. The list opens on every account, most recently on first, 50 a page; a search pages
  through every match. Columns: Account ID, Login, Name, Level, Last on, Page hits, Last IP, Browser ID, Email (each
  heading a sort that keeps the search and the page), then Actions: Edit, Ban, Debug log, Delete (asks first, on a page
  from the server since maintenance task 20, below).
- **An account's page.** Grant New Day, Fix Broken Navs and Allow sign-in without confirmation (Mark Email As Valid
  until maintenance task 16) each have one `--muted` line under them saying what they do; each asks first on a page
  from the server (task 15: the third only, in the browser). Last Page Viewed shows only when the account has a page. The
  Superuser Flags tab (Staff flags since maintenance task 21) offers only the flags that guard something, in the
  navigation's groups (Every flag, Players, World, Game and Records, Staff and testing), each named by what it opens; a
  group heading is a row of its own. Its help states the rule the save applies; a flag the editor cannot change is
  greyed out.
- **The account editor** (`staff/user.php?op=edit`, maintenance task 21; the field table, with 1.1.2's labels, is in
  `MAINT21-20261204.md`). Ten tabs in plain words: Account, Character, Stats, While dead, Gold and gear, Daily and
  personal, Clan, Staff flags, Records and stored values, Companions and fight (1.1.2's eleven, its one-field Specialty
  tab on Stats beside Race). The While dead tab also holds the three Ironman rows (maintenance task 151): Ironman and
  Held among the dead, each a Yes and a No, and New days spent dead, so that staff can see an Ironman and lift its hold.
  Each label is plain words, and a field that is not obvious has one `--muted` line of help
  under its label (`.rz-form-help`, outside the `label`, so the control is named by the label alone). A yes/no field is
  a Yes and a No to choose from (`span.rz-yesno`, `role="radiogroup"`, each choice `--touch-target` tall), posting 1 or
  0 as the select did. The stored values (allowed links, dragon points, buffs, preferences, contributor purchases,
  companions, the fight in progress) are shown decoded, as text (`.rz-stored-value`, a line or a list that wraps
  anywhere): "5 links", each buff by name with its rounds left, each preference as name and value, each companion by
  name with its hitpoints, the foe by name and level; a value that does not decode says "Unreadable" with its size,
  never its text. None of them, and none of the other read-only rows (the account ID, the dates, the IP and computer
  ID, whether the address is confirmed, the referral reward), is a field that posts. Every field that posts keeps its
  1.1.2 name and values; 1.1.2's beta field is gone. At 390px the tabs wrap and each row stacks, label over control.
- **Bans** (`staff/user.php?op=removeban`). The span filter (All, then 1 week to 4 years) over the list; the list opens
  on All: every ban in force by sign-in's rule, soonest ending first and permanent last. Columns: Banned (the IP prefix
  or browser ID, named), Reason, Ends ("Through Dec 05, 2026 (in 2 days)", "Never (permanent)"), Affects (the matched
  accounts by name, each a link to the account: the first five by login, then "and N more"), Banned by, Last refused,
  Actions (Lift ban, asks first on a page from the server since maintenance task 20).
- **Add a ban** (`staff/user.php?op=setupban`). The reason box starts empty; a blank reason is refused in words above
  the form and beside the box ("Not saved: write a reason."), with every value sent kept. The length starts at 14 days;
  0 (permanent) asked first in the browser until maintenance task 20 (a ban can be lifted, so it asks nothing). A plain
  line says what an IP prefix and a browser ID match. The similar accounts are admin tables (Name, Last IP, Browser ID,
  Last on), one for the browser ID and one for each start of the IP, each captioned with what it matched.
- **Petitions** (`staff/viewpetition.php`). Columns: Number, From, Sent, Staff notes, Last updated by, Updated, Actions
  (View, then the status controls), grouped by status in words. The status controls are a labelled select of every
  status but Closed with Set status, and Close (it asks nothing since maintenance task 20: Set status opens it again),
  both POST forms bound to the status shown. Under the list,
  "What each status means": a definition list of each status and a plain line. A petition's page: its record (number,
  from, sent, status, last updated) as a definition list, the status controls, then "What was sent", each stored field
  under its plain label, escaped once, then the staff notes as before.
- **Moderation** (`staff/moderate.php`). The overview shows 25 comments a page, older pages behind Previous, then "Post
  as staff" and the post form after them. The staff section is named Staff chat. The quick ban's reason box starts with
  "Banned for 3 days for comments that broke the game's rules." and its button asked first in the browser until
  maintenance task 20 (the comments can be restored from the audit and the ban lifted, so it asks nothing). The audit is
  an admin table (Restore, Moderator, When, Comment). Since maintenance task 20 a clan hall's comments are named by the
  clan, as text, on every moderation page and in the audit: "Clan hall: Order of the Ember", or "Clan hall of a clan
  that no longer exists (clan 3)".
- **Bios** (`staff/bios.php`). Two plain headings ("Player bios, latest first", "Blocked bios"), each list a list
  (`ul.rz-bios`) with Block or Unblock as a named button, and a `--muted` line in words when a list is empty.

### Staff screens: the World pages (Maintenance task 16)

The World section's pages (`MAINT16-20261203.md`), each in the staff shell, titled as its entry, each list an admin
table (below, "Admin tables"). Every address, op, field name, token and flag check is as before; the old links
(`level=`, `id=`, `op=`) still work.

- **The lists.** Creatures (ID, Name, Level, Weapon, Win message, Death message, Author, Actions), Masters ("Training
  masters, by level"), Weapons and Armor ("Weapons for N dragon kills, by damage", "Armor for N dragon kills, by
  defense"), Mounts ("Mounts by category, cheapest first": Name, Cost, Features, Owners, Actions), Companions, Titles
  ("Titles, by dragon kills"), Taunts, Dag's bounty lists and the Drink Editor ("Drinks at the inn, by ID"). Actions
  are named: Edit, Delete, Activate, Deactivate, Give, Take, Close. Each Delete and Dag's Close ask first, on a page
  from the server since maintenance task 20 ("Staff screens: the pattern", "Asking first").
- **Filters on the page.** Creatures has its search ("Find creatures by name, weapon, death message or author") and the
  level filter ("Level (creatures):", a chip a level naming its count); Weapons and Armor have the dragon kill filter
  ("Dragon kills (weapons):", "Dragon kills (pieces of armor):"), 0 to one past the highest. A `--muted` line over each
  list gives its count. Since maintenance task 20 Dag's bounty lists have "Show:" (All bounties, Open bounties, Closed
  bounties) on every page of the lists and, on a list, "Order by:" (the columns the list shows) and "Direction:"
  (Descending, Ascending), each chip at 1.1.2's address; the list's caption names its order ("Open bounties, by amount,
  descending").
- **The codes help** (Masters, Taunts; `lib/content_editor.php`, `div.rz-codes`). A plain line saying where the codes
  work and that case matters, then a definition list: each code in `code` (`--accent`), what it gives beside it; on a
  phone the meaning goes under its code. The pronouns are named by what `lib/substitute.php` gives (%s him or her, %o
  he or she, %p his or her).
- **The mount and companion forms.** Grouped under plain headings (`h3.rz-form-group`, 20px above and 8px below),
  each group a stacking label-and-field table as before. Availability is a
  select of the places the game has; a stored place it lacks is the first choice, chosen, "Available nowhere: Qexelcrag
  is not a place in this game", with a `--muted` note under the select (`p.rz-form-note`) saying that saving keeps it.
  The list names the same under the mount's or companion's name (`span.rz-cell-note`). A yes-or-no field is a Yes or No
  select (the mount's "Player is invulnerable:"), or a checkbox in its own label (the companion's, as before).
- **A mount's owners.** The Owners cell is a list (`ul.rz-affects`, as Bans' Affects): the first five owners by login,
  each a link to the account for staff who may open Accounts, then "and N more" in `--muted`; "No owner" when none.
- **Pictures** (maintenance task 153, issue #223). The edit pages of a creature, a master and a mount end in the picture
  panel, and so do the Village Editor's pages for a village (its banner) and for a road monster. The panel is described
  under Art, "Pictures staff upload".
- **Nasty words** (`staff/badword.php`). A `--muted` note names the setting as Settings does ("These words are filtered
  only while Filter bad words is Yes in Settings (Chat and player mail).") with a link to its row for staff who may open
  Settings (44px tall on a phone); Test a word; Find a word in the lists, a plain search form; then Good words and Nasty
  words, each a plain heading, its add and remove forms, and its list closed: a `details.rz-word-list` whose `summary`
  names the count ("62 words: show them"), 44px tall, the list in a 1px `--border` box with `--radius-control`, opening
  without script. A find opens both lists with only the words that hold it ("3 of the 62 words hold "ass""), or says
  none does.
- **Players follow-ups.** A quick ban with its reason emptied is refused above the comments in a `p.rz-form-refused`
  (`role="alert"`) and nothing is deleted. A section's own moderation page shows 25 comments a page, as the overview.
  A comment's section is named as the place names it ("(Dark Horse Tavern)"). The Message of the day window is titled
  "Message of the day", and its staff actions are the named buttons Add a message and Add a poll.

### Staff screens: Game and Records (Maintenance task 17)

The Game and Records pages (`MAINT17-20261203.md`), each in the staff shell, titled as its entry, each list an admin
table (below, "Admin tables"). Every address, op, field name, token and flag check is as before; the old links (`cat=`,
`start=`, `op=stats`, `op=referers`, `op=graph`, `op=rebuild`) still work.

- **Modules** (`staff/modules.php`). A filter, "Show": All installed (N modules) first and the default, then each
  category with its count ("Forest (1 module)": one module in the singular), then Not installed (`show=uninstalled`).
  All installed is one list of every installed module, active and inactive, grouped by category (Module, Category,
  Status, Author, Installed, Actions; the headings sort). A category's list adds a Select column and, under the list,
  "With the checked modules:" and its four buttons (Deactivate and Uninstall ask first: since maintenance task 18 on a
  question page, as a row's do, below). A row's actions are named: Deactivate or Activate, Reinstall, Uninstall,
  Settings (or the `--muted` note "No settings"). Deactivate and Uninstall open a question page
  (`section.rz-module-confirm`, the settings confirmation's `--accent` box): its heading asks ("Uninstall this
  module?"), the module's name and file, what happens in plain lines (Uninstall: "Uninstalling deletes, for good:" and a
  list with counts, then what the module's own uninstall step does, then that it cannot be undone and that Deactivate
  keeps everything), then the button that does it ("Uninstall Dag Durnick Bounties") and Cancel, side by side, 44px on a
  phone.
- **A module's settings** (`staff/configuration.php?op=modulesettings`). A `--muted` line names the module ("Settings of
  the module Dag Durnick Bounties.") and, for staff who manage modules, a Back to Modules button opens its category.
- **Game log** (`staff/gamelog.php`). The category filter (All first, each category with its count under the find and
  the dates), then the find and the date range, a GET form (`form.rz-admin-search.rz-gamelog-find`: "Find in entries",
  From and To date fields, Show entries, and "Clear the find and dates" when one is set), a `--muted` line ("34 entries
  match; showing 1 to 34 (page 1 of 1)."), the list (Time, Category, Entry, By; the time with its age in words,
  "14:02:11 (3 hours 5 minutes ago)", since maintenance task 18; a group heading a day, "Thursday, December 3, 2026"),
  and the pager, 50 a page. An entry no account wrote is by "The game"; one by an account deleted since says "Account 12
  (deleted)". Markup in an entry shows as text; its colour codes and lines are kept.
- **Stats** (`staff/stats.php`). A filter, "Show": Totals and averages (the landing page), Top referring players, Last
  sign-ins by day (maintenance task 18; task 17 kept 1.1.2's "Totals & Averages", "Top Referers" and "Logon Graph").
  Totals are a two-column list (Measure, Value) in units ("28.1 seconds", "66 ms", "6.28 MB"; "None yet" with no
  hits). Top referring players: Name, Referrals, Players referred, with a `--muted` line on what white and red mean. The sign-in list: Date,
  Accounts (an `--accent` bar, at most 300px, and the number), Running total.
- **Referring sites** (`staff/referers.php`). A `--muted` line says what the list holds and what Rebuild Sites does (the
  site is the part after `http://` or `https://` up to the first slash; both schemes since maintenance task 18); the
  list (Count, Last seen, Address, Destination, IP) is grouped by site ("example.org: 7 visits, last seen 2 days 7 hours
  ago"), each age in words. Rebuild Sites opens a question page in the same box ("Rebuild the sites of 3 stored
  addresses?"), its button and Cancel. Since maintenance task 20 "Order:" over the list holds the six orders by name
  (Most visits first, chosen by default; Fewest visits first; Most recently seen first; Least recently seen first; By
  site and address; By site and address, Z to A), at the addresses of 1.1.2's three Sort links.
- **Untranslated texts** (`staff/untranslated.php`). The T links switch first (below); a namespace's texts are a list
  (Text, Actions: Translate); the text and its translation sit one above the other with no layout table
  (`dl.rz-untranslated- meta`, `div.rz-untranslated-pair`). With nothing waiting, a panel (`div.rz-untranslated-empty`)
  says so in the translator's language, that the game ships in English, and how many texts wait in other languages.
  Since maintenance task 20 the language is named as players choose it in Preferences ("English", "Français"), and
  "English (the game's default)" for an account that never chose one.
- **The T links switch** (`form.rz-translator-switch`, `lib/translator_switch.php`). A panel with the state in words
  ("T links are off." / "T links are on.") and one button, "Turn T links on" or "Turn T links off", 44px on a phone. It
  is on Untranslated texts and, in a "Translation" section, on a translator's Staff home, which names what the flag
  opens (Untranslated texts, with how many wait, and the translation tool) in place of "Nothing here".
- **Text.** The drink editor says "Drunkenness"; the Message of the day's add forms end with "Back to the Message of
  the day" (`p.rz-admin-back`); the title editor's reset is "Give players the titles of their dragon kills" and asks
  first on a page of its own; the mount form has no "Mount Editor:" line.
- **Game Settings follow-ups.** A setting marked Not saved has the Unsaved row's layout (`.rz-set-marked`: the inset
  bar, `--damage`, and the 12px indent), so a setting refused only because of its pair lines up with the edited one.
  On a phone the setup checklist's links and the links in a locked setting's help are 44px tall.

### Staff screens: the pattern (Maintenance task 18)

What every staff screen is built from, in one place (the survey's eighth step, the admin docs; `MAINT18-20261204.md`).
The sections above give each part in full and each page as built; this is the contract a new staff page, or a
module's admin page (`MODULE-AUTHOR-GUIDE.md`, section 3), builds to.

- **The shell** ("Staff screens", task 13). Every page only staff can open calls `superusernav()` and renders in the
  shell: the header with the Staff mark, the side navigation (Staff home; Players, World, Game and Records; Back to the
  game; only the entries the account's flags allow; the current one marked), This page above the content, and the
  game's own footer with the credits, the license block and the attribution line. The page's title is its entry's
  label. Below 900px the navigation is the Menu at the top, closed, opening with no script.
- **Staff home** ("Staff home", task 14). The dashboard: health tiles (state in words, why, the link to fix it, Needs
  attention never by colour alone), Waiting for staff (counts, each a link) and Recent changes, each part only for the
  flags that open its page. Staff chat is its own page.
- **The admin table** ("Admin tables", task 15; `lib/admin_table.php`). Every staff list is a table with a caption
  (what it holds and in what order), header cells with their scope, a line over it with the count in words, cells
  named for their columns, and an empty state in words. A grouped list has one `tbody` a group.
- **Filters on the page** ("Admin tables", "Filters and pages"; tasks 15 to 17). A row of chips (`nav.rz-filter`), All
  first where there is an All, each chip at an address the page always answered, the chosen one `--accent` filled
  with `aria-current`, a count after its name where it helps. A filter replaces navigation links that chose rows; a
  long list has the pager; a search is a GET form that keeps the filter and the sort.
- **Row actions** ("Admin tables", "One Actions column, last"). One Actions column, last: named buttons and links,
  never bracketed text or a bare icon; a POST for anything that changes data, with its CSRF and one-use intent fields;
  a `--muted` note where an action is missing, saying why.
- **Asking first** (maintenance task 20, Jim's rule of 2026-12-04; the whole game's since maintenance task 21). Every
  action that cannot be undone, a staff member's or a player's, asks first on a page from the server, never in a
  browser dialog: the press shows a question and changes nothing, so it asks with JavaScript off. An action that can be
  undone does not ask. The question (`section.rz-module-confirm` and its kin, `section.rz-staff-question` from
  `resurrection_staff_question()` in `lib/admin_table.php`): the `--accent` box, a heading that asks ("Delete this
  account?"), the thing it acts on named in bold, what changes and what is lost in plain lines with counts where they
  are cheap, then the button that does it, named for what it does ("Delete the account"), and Cancel, a link back to
  where the staff member was, side by side, 44px on a phone. The answer posts back to the same address with the
  action's own fields, a fresh CSRF token, a fresh one-use intent for the same action and state, and `confirmed=1`; a
  used intent is refused, and nothing changes until the answer. It is used for: every Delete on the content lists
  (Creatures, Masters, Weapons, Armor, Titles, Taunts, Mounts, Companions, the Drink Editor), the Message of the day's
  Del (in its window), the Daily News' Del, an account's Delete (with `HOST-GUIDE.md`, section 7's account of what is
  deleted and kept), Grant New Day, Fix Broken Navs and Allow sign-in without confirmation, Lift ban, Dag's Close and
  Clean up, Block on a bio and on a clan's description, web maintenance's new address and Turn off; and, from earlier
  tasks, Modules' Deactivate and Uninstall (from a row or the list's bulk buttons), Rebuild Sites, the title reset, and
  Game Settings' dangerous settings (its confirmation page, each change old to new), and, since maintenance task 153,
  replacing or removing an uploaded picture. The player's own (maintenance task
  21): deleting one's character in Preferences (while `selfdelete` is on; the question says what is deleted and kept,
  as `HOST-GUIDE.md`, section 7 has it), and a clan leader's Remove From Clan (naming the member); since maintenance
  task 22, a founder's Step down (the new rank, and whether another founder can make them founder again); since
  maintenance task 147 a player's Make this my home (what it costs); and since task 151 turning Ironman on in
  Preferences and laying a character to rest for a new one. A question
  names every thing it acts on: the bulk question lists each module chosen (`ul.rz-module-mass-names` for Deactivate;
  one `section.rz-module-mass-item` a module, its name an `h3`, for Uninstall, each with its own losses). An action
  that can be set back asks nothing: a petition's Close (Set status opens it again), Moderation's Delete checked comments
  and Delete checked and ban (Restore in the audit; Lift ban), a ban of any length, Unblock, a mount's or companion's
  Activate and Deactivate, web maintenance's Turn on; a clan's Promote and Demote. No page asks in the browser:
  maintenance task 21 removed the browser question (data-rz-confirm, in `assets/ui/behaviors.js`).
- **Phone cards** ("Admin tables", "On a phone"). At 600px and below each row is a card, each value under its
  column's name; actions, chips, page links and linked names are `--touch-target` tall; nothing is wider than the
  screen at 390px.
- **Text.** Plain words, the page's own names (the entry labels, the flag editor's labels), ages and sizes in units
  ("2 days 7 hours ago", "6.28 MB"), no 1.1.2 shorthand ("1d6h", "Logon Graph").

### Tabs in popups

(Mail is a page of the game since maintenance task 99; the heading stays for the popup frame a module may draw.)

Mail's Inbox and Write are tabs (`nav.rz-mailtabs`, a `role="tablist"` list): real links (`mail.php`,
`mail.php?op=address`), each a 44px secondary tab button (`rz-tab-button`), the current one `--accent` filled with
`aria-selected="true"`, the other `false`. They wrap. Reading a letter keeps Inbox current; the address and write forms
keep Write current. They need no script: each tab is a page.

### The inbox

- A heading ("Mail Box", plain), then a list (`ul.rz-inbox`), unread first and then newest first, as 1.1.2 ordered it.
- Each row: a labelled checkbox in a 44px square (its label, for screen readers only, is "Select: " and the subject);
  then the subject as the row's link (`--text`, weight 500, bold while unread); then the sender and the date on a line
  under it in `--muted`, `--size-small`, a middle dot between. An unread row has a small New badge before the subject:
  20px tall, transparent, a 1px `--accent` outline and `--accent` text. The New and Old scroll GIFs are gone.
- Check All (`data-rz-checkall="msg[]"`, `assets/ui/showform.js`) and Delete Checked are secondary buttons in a row;
  the inbox has no primary action. The form, its fields and its target are 1.1.2's.
- The note under the list (how many letters, the inbox limit, the days they keep) is a plain `--muted` paragraph,
  `--size-small`; an empty inbox says so in `--muted`. Nothing on the mail pages is italic.
- A letter: its subject as the heading (with New while unread), a `--muted` line with "From:" and the sender, "Sent:" and
  the date, the body between two 1px `--border` lines, then the actions: Reply (the one primary, only on a player's
  letter), Delete and Mark Unread (secondary forms), Report to Admin (secondary, not on the game's own letters), then
  Previous and Next as secondary buttons (an end with no letter is the same label marked unavailable).
- The write form keeps task 9's labels; Send is its one primary.

### MoTD items

- Each item is an `article.rz-motd`, a 1px `--border` line under each but the last. Its title in Cinzel
  (`--font-display`, `--size-heading`); for staff, Edit and Del as secondary buttons (Del asks first, on a page from
  the server since maintenance task 20);
  the author and the date on a `--muted` line, `--size-small`, a middle dot between; the body in Alegreya
  (`--font-story`), its line breaks kept.
- A poll is the same item with "Poll:" in `--accent` before its title. Its question is the legend of a fieldset; each
  choice is a radio with its label (the choice and its count, as 1.1.2 wrote them), at least 44px tall, and a bar
  under it: a 6px `progress`, `--accent` on `--raised`, fully rounded, its share of 400 as 1.1.2's image was (no
  `rule.gif`). Vote is the poll's one primary. At most 480px wide.
- Opening the MoTD clears its unread mark as 1.1.2 did (the account's `lastmotd` becomes the newest item's date).
- The petition page is a labelled form with Submit as its one primary; its FAQ pages are plain readable text.
- The translator tool (staff with the translator's flag only) has visible labels for its namespace, text and
  translation; Save & Close is its one primary, Save No Close secondary (Save & Close saves and says "The translation
  is saved.", because since maintenance task 99 there is no window to close).

### Admin tables

- Every admin and editor table scrolls sideways in its own box (task 9's `overflow-x: auto`); the box also holds
  anything positioned inside it (`position: relative`), so a screen-reader-only label never widens the page. No admin
  page scrolls sideways on a 390px phone.
- **A staff list is a table with a caption and header cells** (maintenance task 15, `lib/admin_table.php`; the players'
  pages: Accounts, Bans, Petitions, the moderation audit). The table (`table.rz-admin-table`) sits in a box
  (`div.rz-admin-scroll`, a 1px `--border`, `--radius-control`) that scrolls sideways if the list must be wider than the
  screen; the table takes the box's width. A cell wraps between words, and breaks a word only when it is too long for
  any column the screen can give it (`overflow-wrap: break-word`, so a login, an address or an email stays whole on a
  desktop); a browser ID, 32 characters with no break, may break anywhere (`td.rz-cell-id`). Its `caption` says what the list holds and in what order ("Every ban in
  force, soonest ending first and permanent last"), bold `--text`, left. The header row is `th scope="col"`, left,
  not wrapping; a sortable column's heading is a link. A list that groups its rows (Petitions, by status) has one
  `tbody` a group, headed by a `th scope="rowgroup"` across the row on `--raised`. An empty list is one row in
  `--muted` that says so in words ("No ban is in force.").
- **One Actions column, last.** A row's actions are named buttons and links ("Edit", "Lift ban", "View", "Set
  status", "Close"), never bracketed text or a bare icon, in one wrapping row (`.rz-actions`): outlined controls 32px
  tall on a desktop, `--panel` fill, `--input-border` outline, `--accent` on hover. An action that cannot be undone
  asks first, on a page from the server (since maintenance task 20; "Staff screens: the pattern", "Asking first"):
  Lift ban, Dag's Close, the three actions on an account's page, and every Delete. Where a row has no button for an action, a `--muted` note in `--size-small` says why, in words, where the
  button would be (`span.rz-action-note`: a mount or companion in use, "Deactivate first to delete"); a note about a
  value sits under it in its cell the same way (`span.rz-cell-note`).
- **A line over the list** (`.rz-admin-summary`, `--muted`) gives the count in words and which rows are shown.
- **Filters and pages.** A list's filter is a row of chips (`nav.rz-filter` labelled for screen readers, a `--muted`
  label, then `a.rz-filter-chip`: 32px tall, fully rounded, `--input-border`; the chosen one `--accent` filled with
  `--ground` text and `aria-current`), All first and the default; each chip is an address the list always answered
  (Bans' `duration=`). A filter takes the place of a row of navigation links that chose rows (maintenance task 16: the
  creature levels, the weapon and armor editors' dragon kills; task 17: Modules' categories, the Game log's categories
  and Stats' views), each chip at that link's address; where the list has
  no All, its first value is the default and chosen. A chip may name how many rows it holds after its value ("5 (26)").
  A search over the list (`form.rz-admin-search`, `role="search"`) has its label beside or above the box, never over it. A long list comes in pages (`nav.rz-pager.rz-admin-pager`): Previous, the page numbers around
  this one (the first and last with a gap between), Next; the current page outlined in `--accent` with
  `aria-current="page"`, an end with no page the same label marked unavailable. Every chip and page link is offered
  to the navigation check, and each keeps the search and the sort.
- **A record's fields** (a petition's page) are a definition list (`dl.rz-fields`): the label in `--muted` bold, the value
  beside it, wrapping anywhere; on a phone the value goes under its label. Values are escaped once; line breaks are kept.
- **On a phone (600px and below) each row becomes a card.** The box stops scrolling; the header row is kept for screen
  readers only; each row is a `--border` card with `--radius-control`, each cell a line with its column's name above
  the value (`td[data-label]::before`, `--muted`, `--size-small`), so every value is labelled. The actions, the filter
  chips, the page links and the linked names in a cell are `--touch-target` (44px) tall. Nothing is wider than the
  screen at 390px (checked in a browser, `MAINT15-20261203.md`).
- `showform()` forms (the creature, user, mount and other editors) use task 9's tabs. The module settings editor drawn
  by `lib/typed_editor.php` (`staff/configuration.php?op=modulesettings`) uses the same tabs, one panel a section, each
  panel headed by its section's name, each setting's label above its control; its tab list carries
  `data-rz-tabs-noindex`, so the script adds no `showFormTabIndex` field (that form takes only the settings it
  declares). Save stays secondary.
- Game Settings (the Settings page, `staff/configuration.php`; maintenance task 11, `lib/game_settings.php`) has no
  tabs. At the top, the links to Account mail and Web maintenance (the module settings are This page's disclosure since
  maintenance task 17); then the setup checklist beside the Updates section (one column below 900px), the find box, the
  list of the ten groups, and the groups: each a `<details open>` whose `<summary>` holds the group's `<h2>`, with
  `<h3>` headings inside, the notes the layout declares, and one row a setting: its label (`<label for>`), its help line
  (tied to the control by `aria-describedby`) and its key in small type, the control to the right, under the text on a
  phone. Every state is a word, never a color alone: Passing, Needs attention, Asks first, Locked, Unsaved, Not saved. A
  Save button ends each group and the form. `assets/ui/showform.js` shows the find box (it filters by label, help and
  key, with a "No settings match." line), the save bar (the number of unsaved changes, Discard and Save) and the
  browser's warning before leaving with unsaved changes; with no script those stay hidden and every group is open. The
  script watches the one form marked `data-rz-settings-form`, never the first form on the page (the update status above
  holds forms of its own). A save that changes a setting marked Asks first answers with the confirmation page, each
  change old to new with what it will do, and Confirm and save and Cancel. Its buttons and Save stay secondary.
- Game Settings' Updates section has two action buttons (maintenance task 124, `lib/check_now.php`): **Check for an
  update now** under the update check's rows and **Download the list now** under the compatible list's. Each is the
  ordinary `.button` in an inline form (`.rz-check-now`), with a muted line under it that says what it does (the
  button's `aria-describedby`). The result is a sentence in the page's notice line (`role="status"`). A refusal (a
  minute not yet passed, daily maintenance running) is the alert line above the form with its status (429, with
  `Retry-After`), and a game that cannot run the check shows a status paragraph with the reason in place of the
  button. No state is a color alone.
- Every admin and editor control has a label: visible where the page prints label text, for screen readers only where
  it prints none (a row's checkbox, the second box of a pair). The helpers in `lib/output.php`
  (`resurrection_control_id()`, `resurrection_label_open()`, `resurrection_label_close()`, `resurrection_label_for()`)
  print their label or id on every page (until task 15 they printed nothing in a 1.1.2 skin).
- The moderation page (`staff/moderate.php`) uses the commentary list (task 10) with each comment's checkbox labelled
  ("Select this comment") and its Ban link and section links as before. Since maintenance task 15 the Ban link is a
  named outlined control (`a.rz-comment-ban`, no brackets) beside the checkbox (`span.rz-comment-mod`), 44px on a phone.

### Petition badges

In the header's staff row (`{petitiondisplay}`), the Grotto and Petitions links come first. Grotto is the staff home,
shown to every account whose flags give the Grotto since maintenance task 75. Until then the link was Accounts, the User
Editor, for account editors only. After the links comes one compact badge a petition status, in the order the petition
list groups them: Top level,
Escalated, Unhandled, In progress, Bug or suggestion, Awaiting points, Informational, Closed (maintenance task 15; until
then 1.1.2's header order, Informational before Awaiting Points and Bug). Each badge shows its name in words, then the
count (`.rz-petition-badge-name`, medium weight), for every reader; until task 15 the name was in its `title` and for
screen readers only. Unhandled (unread) is an `--accent` badge with `--ground` text; the others are
transparent with a 1px `--input-border` outline and `--text` count. The row wraps and stays in the line on a phone; on
a game page with the phone header (task 8) the staff row is not shown there, as before. Staff with the Petitions flag
see the row on game pages (other staff have no row); a staff page in the staff shell has none, and its Petitions entry
says how many wait (above, "Staff screens").

## Art (approved)

- **Scene banners** across the top of the page's content card: woodcut style, layered dark silhouettes, light from
  windows, the moon, eyes and gems; art palette colors only (below).
- **Portraits** in an arched frame tinted by race (players) or creature type (creatures; Phase 5 task 14, "Foe
  portraits" below).
- **Icons**: line icons on a 24px grid, 1.8 stroke, colored by meaning (health green, damage, magic, gold accent).
  The character panel's 18 (`assets/icons/`, Phase 5 task 13), and since task 140 one for each mount category, are
  drawn at 16px beside their labels. The list and where each is used are under Character panel, Icons.
- **Every image slot has a fallback**: a page with no scene of its own shows the fallback scene, a race with no
  portrait of its own the unknown portrait (a race module may name its own file; "Race portrait" below), a
  female character with no female portrait her race's, a foe with no portrait of its own its type's fallback or the
  unknown one, a mount with no portrait of its own its category's or the neutral mount's, a missing icon nothing (the
  text label stays). A lookup never gives a broken URL: a missing file means no image.
- The scenes, portraits and icons are Phoenix 2:33 LLC's original SVG art, in `assets/` under CC BY-SA 4.0
  (`assets/LICENSE`; Phase 5 task 5). Credit: "Art by Phoenix 2:33 LLC, CC BY-SA 4.0". `assets/LICENSE`
  covers `assets/scenes/`, `assets/portraits/`, `assets/icons/` and `assets/brand/`, and the four icon files
  (`favicon.png` and `favicon.svg` in `assets/brand/`, `favicon.ico` and `apple-touch-icon.png` in the game's top
  folder). The game's icon, the green L (`assets/brand/` and those four files, maintenance task 28), is Copyright (c)
  2026 Dragonsys under the same license, credited "Icon by Dragonsys, CC BY-SA 4.0". The header banner, also in `assets/brand/`, is by Dragonsys,
  Copyright (c) 2026 Dragonsys, under the same license, credited "Art by Dragonsys, CC BY-SA 4.0" (maintenance task 144).
- The raster art in `assets/custom/` (Custom art, below) is generated art by Dragonsys, under CC BY-SA 4.0 by its own
  `assets/custom/LICENSE`, credited "Art by Dragonsys, CC BY-SA 4.0". The game shows it in place of the SVG of the
  same folder and name.

### Image rules (Phase 5 task 5)

- **Scene banner.** An `<img>` (the template's `scene` part) at the top of the content card, edge to edge inside its
  rounded top corners, a 1px `--border` line under it. The picture is as wide as the card and as tall as its own shape
  needs (`width: 100%`, `height: auto`), up to `--scene-max-height` (320px), so the whole picture shows wherever that
  fits. For the 3:1 scenes that means a card up to 960px wide, which covers phones and most game pages. On a wider card
  the banner stays the card's width and 320px tall. On a game page the picture then shows whole, centered
  (`object-fit: contain`), and the sides show a second copy of it, `.rz-scene-fill` (the same file, `alt=""`,
  `aria-hidden="true"`), covering the banner behind it, blurred and darkened (`filter: blur(20px) brightness(0.55)`,
  scaled by 1.15 so the blur's edge is clipped). The picture is never trimmed and never left with bare bars
  (maintenance task 68, issue #80). The home page's full-width banner trims its picture evenly top and bottom instead
  (`object-fit: cover`, centered) and hides the fill. Maintenance task 62 (issue #67) gave every banner that trim. Until
  then the banner was `--scene-height`, 240px, tall, and `--scene-height-phone`, 150px, on a phone, and the picture was
  cropped to fill it at every width. The safe frame's own stylesheet hides the fill, so a page without the stylesheet
  shows the picture once. The `width` and `height` attributes are the file's own size (1200x400 for the generated
  scenes, 1200x320 for the SVG ones), so the banner's space is kept while the picture loads.
- **Which scene.** `src/Ui/Art.php`, by page script: `home.php`, `village.php` and `getready.php` the village,
  `forest.php` the forest (its fights included), each place's own page its place and a bundled module's page the place
  it happens in (task 12, "Location scenes" below), every other player page the fallback. No scene in a module's popup
  frame, on superuser and editor pages (a page that called `check_su_access()`), or on the operator pages (not
  installed, database error, upgrade needed, game unavailable). A module names its own scene for its pages through the
  `scene` hook: it gets `script`, `scene` and `alt`, and may set `scene` to another file in `assets/scenes/` (with
  `alt`) or to `''` for none. A name with no file is ignored. Since maintenance task 110 (issue #95) a page may choose
  a more particular scene ("More particular scenes" below), and the hook gets the scene that is shown. Since task 111
  (issue #162) it may also set `file` to a banner of the module's own ("A module's own banner" below).
- **Race portrait.** An `<img>` (the template's `portrait` part) at the top of the character panel, in its own
  `--panel` card, `--portrait-width` (64px) wide, beside the player's name (Cinzel 700, `--text`) and race (`--muted`,
  `--size-small`). Since task 7 the panel's portrait is in its header card (the `statportrait` part; "Character
  panel" above), and the `portrait` part is the header's. Below `--breakpoint-phone` (task 5) it moved into the header
  beside the controls, `--portrait-width-phone` (44px) wide, the image only; since task 8 the signed-in phone header
  shows it through its own `phoneportrait` part, the same size, and the header's slot stays hidden on a phone. `width` and `height` attributes: the file's 200x240. Signed out: none. The portrait is
  the player's race lowercased (`human`, `elf`, `dwarf`, `troll`); any other race, or none, gets `unknown`, unless
  the race's module names a portrait of its own with the `raceportrait` hook (maintenance task 105, issue #74). That is
  a WebP or PNG in `assets/<module>/`, a regular file at most 400 KB whose type matches its extension and whose sides
  are 64 to 2048 pixels, shown at the same widths, with `width` and `height` attributes the file's own. A file that
  fails any check is ignored and the portrait is `unknown`. Since maintenance task 92 (issue #106) a female character (the account's `sex` is 1) has her race's female portrait,
  `assets/custom/portraits/race/<race>-female.webp` (`human-female`, `elf-female`, `dwarf-female`, `troll-female`),
  and while she is dead the female shade, `shade-female.webp`, whatever her race. A male character, a race with no
  female file (a module's race, one not chosen yet) and a female character whose file is missing keep the race's
  portrait, so a lookup still never gives a broken URL. The page header, the character panel and the phone header
  choose it the same way, from the account's current `sex` and `alive`, so it changes when either does. A player-
  against-player victim's card follows the victim's `sex` the same way (a foe is alive, so never the shade). The
  female files are 1146x1372 with a transparent edge like the race portraits, and have no SVG: the SVG fallback stays
  the race's.
- **Alt text** comes from the same data: a scene's is the place's name (the village's and the inn's names from their
  settings, the other places' names translated, and for the fallback the page's own title; a module's hook may give its
  own), a portrait's the race as the character panel
  shows it. Plain text, escaped; an image without alt text is not shown.
- **Files.** Plain SVG drawings: no script, no event attribute, no `foreignObject`, no `href` or other external
  reference, every color from the art palette, each under 16 KB. `tests/tooling/test_art.py` checks them.
- **Custom art** (maintenance task 49): a WebP or PNG in `assets/custom/`, the same folder and name as an SVG, is shown
  in its place, and its `width` and `height` attributes are the image's own size. The training masters' are 1254x1254,
  so a master's card portrait is square. The race portraits are 1146x1372, the creature fallbacks 1199x1312, the seeded
  creatures and the Green Dragon 600x657 (batch 3, maintenance task 51), and the scenes 1200x400, shown whole or
  trimmed to the banner as the SVGs. A custom file is a raster image and is not held to the SVG rules above. It is
  listed with its SHA-256 in `assets/custom/SHA256SUMS` and is at most 400 KB. `tests/tooling/test_custom_art.py`
  checks them.
- **Custom art URLs** (maintenance task 92, issue #106): a custom file's `src` carries `?v=` and the first 12 hex
  characters of the SHA-256 of the file's bytes (`AssetUrl::versioned()`, read once per request), so a file replaced
  under the same name (the male elf's portrait was) is fetched again by a browser or CDN that kept the old one, and an
  unchanged file keeps its URL and its cached copy. The `width` and `height` come from the file, not from the URL. The
  SVGs keep plain URLs. `tests/unit/ArtTest.php` checks both.

### Foe portraits (Phase 5 task 14)

Batch 4, approved by Jim on 2026-11-05: 313 portraits, 200x240 like the race portraits, each an arched frame tinted by
creature type, drawn from the parts kit `assets/portraits/creature/kit.json` by
`scripts/art/build_creature_portraits.py` (`assets/README.md` has the kit, the generator and how to rebuild). The battle
screen's foe cards show them ("Fighter cards" above). `Art::foe()` picks one by the fight's type (lib/battle.php's
`$options['type']`, as the route stored it):

| Fight | Portrait | File |
|---|---|---|
| `pvp` | the victim's race portrait, by the victim's race (task 5's lookup: human, elf, dwarf, troll, else unknown); a female victim's is her race's female one (task 92) | `portraits/race/<race>.svg`, `custom/portraits/race/<race>-female.webp` |
| `dragon` | the Green Dragon's | `portraits/creature/green-dragon.svg` |
| `train` | the master's, by its `creatureid` (the masters table's id, the masterid: 1 to 14 seeded) | `portraits/master/<masterid>.svg` |
| any other (`forest`, `graveyard`, a module's) | the creature's, by its `creatureid` (288 seeded, 1 to 320 with gaps) | `portraits/creature/<creatureid>.svg` |

The rules:

- **By id, not by name.** A creature or master has its own portrait when its id is one the kit drew: a seeded one.
  A seeded creature renamed in the editor keeps its id's portrait, and so does a forest foe whose name the fight
  prefixes ("Elite", "Savage" and the others). The masters and the creatures share ids (both tables start at 1), so
  the fight's type decides which folder: a training fight's foe is a master.
- **Fallbacks.** A foe with no portrait of its own (a creature added on the Creatures page, a module's creature with
  no id or an id the kit does not have, a master added on the Masters page, the forest's "evil doppleganger" when no
  creature fits the level) gets the fallback of its creature type, `portraits/creature/fallback/<type>.svg`: humanoid,
  beast, undead, spirit, monster, demon, construct, plant, dragon, or unknown (the hooded traveller). The type comes
  from the `creatureportrait` module hook: it gets `creature` (the foe as the fight stores it), `fight` (the fight's
  type) and `type` (`unknown`), and may set `type` to one of the nine; anything else, or no module, is unknown. The hook
  is asked only for a foe with no portrait of its own, once per card. It may also set `src` (maintenance task 138,
  issue #212) to a picture its module ships for the foe, a WebP or PNG in `assets/<module>/` that passes the race
  portraits' checks (`Art::moduleFile()`: a safe path inside `assets/`, a real file, its type by its contents, at most
  400 KB, 64 to 2048 pixels each way); the card shows it, at the same 80px width and with a versioned address, in
  place of the type's fallback. Anything that fails a check is ignored and the type decides.
- **A picture staff uploaded comes first** (maintenance task 153, "Pictures staff upload" below). A creature, a master or
  a Villages road monster that has one shows it, at the same 80px width, in place of the game's own portrait, a
  module's picture and the type's fallback.
- **Never a broken URL.** Every lookup returns a file that exists, or nothing; an empty alt text means no image. A
  missing fallback falls back to unknown.
- **Alt text** is the foe's name as the card shows it, plain text, escaped.
- **Old skins.** Until task 15 only the Resurrection template had the slot, and a 1.1.2 skin's battle pages were byte
  for byte as before; the skins are gone.

### Mount art (maintenance task 140)

Batch 5 (the SVGs) and batch 6 (the WebPs), generated by Dragonsys for issue #216: five portraits, shown as WebPs, and
an icon. The SVGs use only colors already in the art palette.

**Portraits.** In the creature portraits' style: an arched frame and a front-facing head. As for the creatures, the
pictures shown are the generated WebPs in `assets/custom/portraits/mount/` (600x657 for a mount's own, 1199x1312 with a
transparent edge for a fallback). The 200x240 SVGs in `assets/portraits/mount/` stay as the fallbacks they replace:
`1.svg`, `2.svg` and `3.svg` for the three bundled mounts by `mountid` (the mounts table's: 1 Pony, 2 Gelding, 3
Stallion), `fallback/horses.svg` and `fallback/unknown.svg`. The stables' Examine page shows one (`rz-mountportrait`,
`--portrait-width-foe` wide, 80px as a foe's card portrait, above the "Creature:" line), through the template's
`mountportrait` part and `resurrection_mount_image_html()`. The part is
`<img class="rz-mountportrait" src="{src}" alt="{alt}" width="{width}" height="{height}">`, the same line in
`templates/resurrection.htm` and the safe frame, and a template without it shows the page as before. The `src` and
`alt` are escaped, and the `alt` is the mount's name with color codes dropped. `Art::mount()` picks the first of these
that exists:

1. the mount's own, by `mountid`: `custom/portraits/mount/<mountid>.webp` (or `.png`; a host's own file under that name
   replaces it, shown at the file's own size, as the other custom art is), or `portraits/mount/<mountid>.svg` where there is none;
2. a file a module named with the `mountportrait` hook (`docs/MODULE-AUTHOR-GUIDE.md`), checked as a race module's
   portrait is (`Art::moduleFile()`); asked only for a mount with no file of its own, once for each mount in a request;
3. the category's fallback, `portraits/mount/fallback/<category>.svg` (or `custom/`), the mount's `mountcategory`
   lowercased with each run of anything but letters and digits one hyphen, trimmed of hyphens (Horses is `horses`);
4. the unknown mount's, `portraits/mount/fallback/unknown.svg`, for any category with no file (Camels, Pferde, none).

Since maintenance task 153 a picture staff upload for the mount comes before all four ("Pictures staff upload" below).

Never a broken URL: a missing file, or an empty name for the alt text, gives no image and the page shows what it showed
before.

**Icon.** `assets/icons/mount-horses.svg` is generated at 24x24, in `#C08650` and the 1.8 stroke like
`icons/mount.svg`. It is for the Mount row of the character panel, which has one icon for each mount category
(`icons/mount-<category>.svg`, the category as above). The row shows it through the `labelicon` part at the same 16px
size and style as every other row's icon (`Art::mountIcon()`, `resurrection_mount_icon_html()`). A category with no icon
gets the plain `mount` icon, and the owner's own file in `custom/icons/` replaces either. The panel shows no portrait.

`tests/unit/ArtTest.php`, `tests/unit/CharacterPanelTest.php` and the stables test in
`tests/tooling/test_web_application.py` check it.

### Location scenes (Phase 5 task 12)

Batch 2, approved by Jim on 2026-11-01: 17 scenes, one per place, 1200x320 like batch 1, in the art palette's colors.
With batch 1's village, forest and fallback, these are all the scenes (`assets/scenes/<scene>.svg`):

| Scene | Page | Alt text (the place's name) |
|---|---|---|
| `village` | `home.php`, `village.php`, `getready.php` | the `villagename` setting (default "Degolburg") |
| `forest` | `forest.php`, its fights and forest specials | "The Forest" |
| `inn` | `inn.php` | the `innname` setting (default "The Boar's Head Inn") |
| `bank` | `bank.php` | "Ye Olde Bank" |
| `weapons` | `weapons.php` | "MightyE's Weaponry" |
| `armor` | `armor.php` | "Pegasus Armor" |
| `healer` | `healer.php` | "Healer's Hut" |
| `gardens` | `gardens.php` | "The Gardens" |
| `rock` | `rock.php` (the Veteran's Club too, until its own scene has a file) | "Curious Looking Rock" |
| `train` | `train.php` | "Bluspring's Warrior Training" |
| `stables` | `stables.php` | "Merick's Stables" |
| `mercenarycamp` | `mercenarycamp.php` | "Mercenary Camp" |
| `gypsy` | `gypsy.php` (the seance too, until its own scene has a file) | "Ze Gypsy Tent" |
| `lodge` | `lodge.php` | "JCP's Hunter Lodge" |
| `clan` | `clan.php` | "Clan Halls" |
| `graveyard` | `graveyard.php` | "The Graveyard" |
| `shades` | `shades.php` | "Land of the Shades" |
| `dragon` | `dragon.php` (the fight in the lair; the approach is `forest.php`, so the forest) | "The Green Dragon's Lair" |
| `fields` | `pvp.php` | "The Fields" |
| `fallback` | every other player page | the page's own title |

The rules:

- **By page script** (`Art::PLACES`). The names are the village's own: the inn and the village by the settings an
  administrator sets (a renamed inn is named anew everywhere its scene shows, the module pages at the inn included);
  the others are the village's nav labels, translated with the `scenes` schema as "The Forest" is. Color codes are
  left out.
- **Module pages** (`runmodule.php`) take the scene of the place the module's page happens in, by what the module declares
  in the `art` key of its `_getmoduleinfo()` (`\Resurrection\Ui\ModuleArt`; maintenance task 169, issue #281, moved the lists out of `Art`). Cedrik's potions, Dag Durnick's bounties and the drinks are at the inn, Crazy Audrey's visit is in the village square, and the outhouses are in the forest.
  Since task 110 eight of these modules, since task 115 the contract board, since task 118 the Villages module's
  pages and the dwarf village's Great Kegs of Ale, and since task 163 Seth's song and the visits with Violet and Seth (the inn's own pages since task 168, issue #281, so
  chosen by the inn's `op` below, not by a module) have a scene of their own when its file is there ("More particular scenes" below). The module is the one `runmodule.php` ran, recorded before its run function, so a hook that loads
  another module does not change it. The drink editor (`act=editor`) is an editor page and shows none,
  also for a player with the module's own edit preference, who never passes `check_su_access()`. Every other module
  page shows the fallback, named by its title.
- **Third-party modules** keep the `scene` hook: it is asked with the scene the static maps chose and may name another,
  or since task 111 a banner of their own ("A module's own banner" below).
- **Forest specials** (the fairy, the gem and gold finds, the foil wench, the glowing stream, the gold mine, Crazy
  Audrey's forest visit) run inside `forest.php` and show the forest. The Dark Horse's encounter does too, until its
  scene has a file: it names that scene itself for every page it draws (the module's `art` key `event`, task 110).
- **No scene** in a module's popup frame, or on superuser, editor and operator pages, whatever the script.

### More particular scenes (maintenance task 110)

Issue #95: 20 more scenes, and twelve added since (task 115's `contracts`, task 118's `travel`, `road`,
`greatkegs`, `bestiarium`, `gadrielsweapons` and `bertoldsbestiary`, task 149's `motd` and `petition`, and task 163's
`violet`, `seth` and `sethsong`), all 1200x400 WebP files generated by
Dragonsys, in `assets/custom/scenes/<scene>.webp` (or `.png`) with a line in `assets/custom/SHA256SUMS`. They have
no SVG. The game shows one only while its file exists, and otherwise the scene the page showed before it, so the art
can arrive one file at a time and no page ever has a broken image. The alt text is the place's name, translated with the `scenes` schema, except the four villages' and the
tavern's, which are their modules' own settings (a renamed village is named anew). The barmaid's, the bard's and the
song's alt texts name the part, "The Barmaid", "The Bard" and "The Bard's Song", because the two characters' names are
game settings that staff can change.

Since task 163 (issue #261) all 52 scenes, these 32 and the 20 that replaced an SVG, are generated art in a softer
painted look that follows the modules' banners; the first 49 were generated again with the same subjects and kept their names.

| Scene | Where it shows | Without its file |
|---|---|---|
| `mausoleum` | `graveyard.php` ops `enter`, `restore`, `haunt`, `haunt2`, `haunt3` | `graveyard` |
| `ritual` | `graveyard.php` ops `question`, `resurrection` | `graveyard` |
| `veteransclub` | `rock.php` showing the Veteran's Club | `rock` |
| `innroom` | `inn.php?op=room` | `inn` |
| `bartender` | `inn.php?op=bartender` | `inn` |
| `seance` | `gypsy.php?op=talk` | `gypsy` |
| `clanhall` | `clan.php` showing a member's own clan hall | `clan` |
| `news`, `hof`, `mail`, `warriors` | `news.php`, `hof.php`, `mail.php`, `list.php` | the fallback |
| `motd`, `petition` | `motd.php`, and `petition.php` with the F.A.Q. pages, for a visitor not signed in too (task 149, issue #241) | the fallback |
| `darkhorse` | the tavern's every page, found in the forest or on the Villages module's road, and its games' pages | the forest, the fallback |
| `crazyaudrey` | the `crazyaudrey` module's pages | `village` |
| `cedrikspotions`, `dag` | those modules' pages | `inn` |
| `contracts` | the `contracts` module's page, every op (task 115, issue #39) | the fallback |
| `outhouse` | the `outhouse` module's pages | `forest` |
| `sethsong` | the inn's page Listen to Seth the Bard, `inn.php?op=bard` (task 163, issue #261; the `sethsong` module's page until task 168) | `inn` |
| `violet` | the inn's visits with Violet, `inn.php?op=flirt` and `op=chat`: a man's flirt, a woman's chat and gossip (`Art::INN_PARTNER_SCENES`) | `inn` |
| `seth` | the inn's visits with Seth: a woman's flirt, a man's chat (`Art::INN_PARTNER_SCENES`) | `inn` |
| `travel` | the `villages` module's pages: the roads and a road's confirmation (task 118, issue #173; its help page was removed in task 123, issue #185) | the fallback |
| `road` | the `villages` module's pages on the road: the ambush, its fight, the run, a roadside event, the way on (the module's `art` key `variant`) | `travel` |
| `greatkegs` | the `racedwarf` module's page (`op=ale`), and the `drinks` module's pages in the dwarf village | the fallback, `inn` |
| `bestiarium`, `gadrielsweapons`, `bertoldsbestiary` | `mercenarycamp.php`, `weapons.php`, `stables.php` in the dwarf, elf and human village | `mercenarycamp`, `weapons`, `stables` |
| `romar`, `qexelcrag`, `glorfindal`, `glukmoore` | `village.php` in a race village (below) | `village` |

A race village is the village that `racedwarf`, `raceelf` or `racetroll` names with its `villagename` setting, or the human
village, which the Villages module names with its own `villagename` setting (the scene is the module's, so a renamed village
keeps it), and only while the village is a place the game has, which is so while the Villages module is active (maintenance
task 174, issue #281: Human is the game's own race and has no module). In the capital the village scene stays.

The inn's visits with Violet and Seth take the scene of who the player is talking to, and that is decided by the player's
sex and the page's `op`, never by the names the barmaid and the bard have as settings. A man flirts with Violet
(`inn.php?op=flirt`) and chats with Seth (`op=chat`); a woman flirts with Seth and chats and gossips with Violet, whatever
the `act`. `resurrection_scene_html()` passes the player's sex to `Art::scene()`, and `Art::INN_PARTNER_SCENES` (sex => op
=> scene) holds the answer; any other `op` keeps the scene it has in `Art::OP_SCENES` (the song is `op=bard`), and so does
a missing file. Until maintenance task 168 these were the `lovers` module's pages, chosen by `Art::MODULE_PARTNER_SCENES`.

The rules: `src/Ui/Art.php` keeps the maps of the game's own pages (`PAGE_SCENES`, `OP_SCENES`, `INN_PARTNER_SCENES`, `STATE_SCENES`); each bundled
module's scenes are in its own `art` key (task 169). The page says which state it shows (`resurrection_scene_variant()`: `rock.php`,
`lib/clan/clan_start.php`, the `villages` module's road). The race village and a race village's own places are worked
out from the player's location (`resurrection_race_village_scene()`, `resurrection_race_place_scene()`; task 118). A
state's scene counts only on the page whose place it replaces, and a module's only on its own page. An encounter that
runs inside another page names its own scene for all its pages (the `event` of the Dark Horse module's `art` key), wherever it
runs. The popup frame, superuser, editor and operator pages still show none.

### A module's own banner (maintenance task 111)

Issue #162: a module with a place of its own can show its own banner picture, as a race module can bring its own
portrait (task 105). The `scene` hook sets `file` to `assets/<module>/<name>.webp` (or `.png`). The banner slot is the
same, so the rules above hold: the same `<img>`, at the file's own `width` and `height`, shown whole up to
`--scene-max-height`, with the fill copy beside it on a wide card. Because the slot is made for 3:1 art, the game
accepts a banner only from 2.5:1 to 3.5:1, 600 to 2400 pixels wide and 200 to 800 high (half to double the 1200x400
scenes). It must be at most 400 KB, WebP or PNG, in the folder of the module that named it, and never a link. Its URL
carries the version stamp the custom art's addresses have. The alt text is the hook's `alt` (escaped, color codes
removed) or the page's own title. A banner that fails any check is not shown, and the page shows what it would show
without it.

The order: a valid `file`, then the hook's `scene` (`''` for none), then the page's more particular scene (task 110)
when its file exists, then the page's usual scene. `Art::moduleScene()` checks the file, and `resurrection_scene_hook()`
(`lib/pageparts.php`) asks the hook module by module so the file is checked against the folder of the module that
named it. The popup frame, a module's editor page, and superuser and operator pages still show none. At phone width
there is no new CSS: the banner is the existing slot, 100% wide with its height from the file's own shape.

### Pictures staff upload (maintenance task 153)

Issue #223: staff give a picture to a creature, a training master, a mount, a Villages road monster or a village. These
pictures are the host's own. They are not under the game's art license (`assets/LICENSE`), they are never shipped with
the game, they stay through an upgrade, and the game shows no credit for them. Each is stored as
`assets/uploads/<kind>/<number>.webp`, the number being the thing's ID and the kind `creature`, `master` or `mount`, or one
a module that is on declares for its own editor (`upload_kinds`; the Villages module's are `villages-monster` and
`villages-village`); the folder's own `.htaccess` serves those WebP files and nothing else.

**The panel.** The edit page's last section is headed "Picture" (a village's "Banner"; `h3.rz-form-group`). With a
picture in use it shows it, 150 by 164 pixels for a portrait and 300 by 100 for a banner, with the line "This is the
picture staff uploaded. Players see it wherever the game shows this one."; with none it says "No picture has been
uploaded." and what players see instead. Under it is one form: a file field with its own label ("Picture to upload", or
"New picture to replace it"), a note (`p.rz-form-note`) with the file's limits, a required check box in its label, "I
have the right to use this image in this game.", and the one primary button, "Upload the picture" or "Upload and
replace". A second note says the picture is not under the game's license. A picture in use also has "Remove the
picture", a form of its own. A first upload asks nothing. Replacing and removing ask first on a page from the server;
the question for a replacement shows the picture in use beside the new one. Where PHP has no GD with PNG and WebP, or
the game cannot write to `assets/uploads/`, the panel has no form and one `p.rz-form-note` says why.

**The file.** A PNG or a WebP, judged by its contents, at most 2 MB. The game decodes it and writes a fresh WebP, so
nothing of the uploaded file but its pixels is kept, and the result is at most 400 KB. A portrait may be 64 to 2048
pixels each way; its middle is cut to the 600 by 657 proportions and scaled to that size. A banner may be 600 to 4096
pixels wide and 200 to 2048 high; its middle is cut to 3 by 1 and scaled to 1200 by 400, like the other scenes.

**Where it shows.** Before every other picture of the thing: the game's own, the owner's custom file, a module's, and the
type's or category's fallback. A creature's or a master's is on the fighter card ("Foe portraits"), a mount's on the
stables' Examine page ("Mount art"), and a road monster's on its card, through the Villages module's `creatureportrait`
answer. A village's banner is on that village's own page in place of the shared scene, through the module's `scene`
hook, and the banner slot's rules above hold. The address carries the version stamp the custom art's addresses have.
Removing the picture, or deleting the thing, brings back what was shown before.

### Art palette (Phase 5 task 5)

Every color the batch 1 files use. Future art stays within it, or extends it here in the task that adds the art.
Batch 2 (the location scenes, task 12), batch 3 (the character panel's icons, task 13), batch 4 (the foe
portraits, task 14) and batch 5 (the mount portraits, maintenance task 140) use only these colors. The icon
(`assets/brand/resurrection-eye.svg`, Phase 6 task 17) added two. Its successor, the green L
(`assets/brand/enhanced-l.svg`, maintenance task 28), replaced them with its own.
Colors that are also UI tokens are named; transparency comes from `opacity` and `stroke-opacity`, not from new colors.

| Color | Token | Use in batch 1 |
|---|---|---|
| `#050403` | | Unknown traveller's hood shadow |
| `#0C130F` | | Forest, nearest trees |
| `#0E0C0A` | | Portrait silhouettes |
| `#0E2A0B` | | The game's icon: the L's shadow (maintenance task 28) |
| `#101814` | | Village and fallback, near tree line |
| `#142019` | | Forest, middle trees |
| `#16201B` | | Forest sky |
| `#16211B` | | Village and fallback, far tree line |
| `#163312` | | The game's icon: its edge and lower bevel (maintenance task 28) |
| `#17140F` | | Ground in the village and fallback |
| `#1B2621` | | Night sky, village and fallback; the moon's shadow |
| `#1C2433` | `--raised` | Portrait arch fill (maintenance task 27) |
| `#1F1A14` | | Human's hair |
| `#1F2A1C` | | Troll's brow |
| `#1F2E25` | | Forest, far trees |
| `#20283A` | | Halo of undead and unknown foes, the unknown traveller (maintenance task 27) |
| `#221C15` | | Village road |
| `#222B3B` | | Halo of humanoid foes, the dwarf (maintenance task 27) |
| `#232A20` | | Troll's halo |
| `#232D3F` | `--track` | Halo of construct foes (maintenance task 27) |
| `#24211C` | | Unknown traveller's halo |
| `#251E16` | | Village houses |
| `#252A2C` | | Elf's halo |
| `#252C3A` | | Halo of dragons, the human (maintenance task 27) |
| `#262E40` | | Halo of monster foes (maintenance task 27) |
| `#2A2219` | | Forest path |
| `#2A2838` | | Halo of demon foes (maintenance task 27) |
| `#2C2720` | | Dwarf's helm ridge, human's collar |
| `#2E2620` | | Dwarf's beard |
| `#30271C` | | Village roofs |
| `#3A3329` | | Dwarf's helm, the village's stone |
| `#46863A` | | The game's icon: its face (maintenance task 28) |
| `#6B563F` | | Inn sign bracket |
| `#7FB069` | `--health` | Troll's frame |
| `#8FB8D9` | `--magic` | Elf's frame and jewel |
| `#9A917F` | `--code-colLtBlack` | Unknown traveller's eyes |
| `#9AA8BF` | `--muted` | Defense and armor icons (maintenance task 27) |
| `#9CCB8A` | `--narrative` | Forest mist, the village's rune |
| `#A99F8D` | | Unknown traveller's frame |
| `#C08650` | | Inn sign |
| `#C4936A` | `--code-colDkOrange` | Dwarf's frame, helm band and beard rings |
| `#D9A84E` | `--accent` | Lit windows, human's frame and brooch |
| `#E3CF9A` | `--code-colLtYellow` | Dwarf's eyes |
| `#E4EAF4` | `--text` | Spirit and soulpoints icons (maintenance task 27) |
| `#E8826A` | `--damage` | Eyes in the forest |
| `#E9D27C` | | The moon, elf's circlet, troll's eyes |
| `#ECE4D4` | | Stars, troll's tusks |
| `#F4F8F1` | | The game's icon: the L (maintenance task 28) |

## Accessibility (approved)

- Text contrast 4.5:1 or better against the color behind it.
- Touch targets 44px or more in both directions (nav rows, tabs, buttons, inputs). On a phone (task 8) also the skip
  link, the footer's Credits and source links, the credit to Resurrection's three links (taller, never smaller), a
  form's buttons, the commentary's paging links and the mail page's Inbox and Write links.
- **Tap targets (Phase 6 task 19, N3 and N8 site-wide).** On a phone (390 x 844), every visible link, button, select,
  checkbox and radio on every page is at least 44 x 44 px, a checkbox or radio by its label; the rules sit in
  `assets/ui/resurrection.css` under `--breakpoint-phone` only, so the desktop does not change. The one exemption is
  running text: a link inside a sentence of game prose, where a 44 px box would break the sentence. A link alone in a
  table cell or a nav row is never running text. The exemptions, each named in `tests/browser/tap_targets.py`:
  - `about.php`: the links inside its 1.1.2 paragraphs ("by Seth Able Robinson", "under a Creative Commons License",
    "at DragonPrime"), whose markup stays 1.1.2's byte for byte;
  - `about.php`: the links inside its own sentences since maintenance task 22, "jimlunsford.com" on the About page and
    "LICENSE.txt, NOTICE and assets/LICENSE" on the License page;
  - `petition.php`: "FAQ" in the petition form's sentence "please check out the FAQ.";
  - `staff/viewpetition.php`: an address inside the petition's own text, which the page turns into a mailto link where
    it stands.

  `python3 tests/browser/tap_targets.py` checks it: it crawls every page four roles reach (signed out, a living
  player, a dead player, a superuser; the mail, petition and MoTD pages included) and fails on any other target under
  44 x 44. It needs a browser, which CI does not have, so it is a local check, recorded in the task's evidence doc;
  its `--old-css` mode checks that a phone-only change moves nothing at 1440.
- **The staff shell (maintenance task 13).** At 390 x 844 with scripts off, every staff page an administrator reaches
  by links from Staff home is no wider than the screen, its Menu closed (a 44px target) with the navigation hidden; a
  tap opens the Menu, and its entries work. `python3 tests/browser/staff_shell.py` checks it with a browser, so it is a
  local check, recorded in the task's evidence doc; `tests/tooling/test_ui_template.py` checks the markup and the
  stylesheet rules it rests on.
- Real links (`<a href>`), real buttons and labelled inputs: no click handlers on plain elements.
- Alt text or `aria-label` on every image; decorative art gets `alt=""` and the information is in text.

Set here: a visible focus ring (2px `--accent` outline, 2px offset) on every focusable element; motion limited to
short fades, none under `prefers-reduced-motion: reduce`.

## Open items

None. Closed on 2026-10-30: the outline contrast item (Jim chose `--input-border` `#6E6452`, see Palette).
