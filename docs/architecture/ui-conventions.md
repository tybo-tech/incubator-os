# UI conventions and custom CSS backlog

Status: current. Last updated: 2026-11-29.

This note records the visual direction for new and redesigned screens, and keeps an
honest inventory of the custom CSS that still needs cleaning up. It is deliberately
practical: follow it when building, update it when the direction changes.

---

## 1. The reference pattern

The settings screen is the reference for configuration and admin surfaces:

- A single page title, a short description, and a status pill for the current context.
- **Horizontal tabs** for sections, not one long form.
- A **two-column layout**: the form on the left, a **live preview** on the right.
- Each section has one job, one description, and one save action.
- Cards are white on a light slate background, with a subtle border and almost no
  shadow.
- Toggles carry a plain-language consequence next to them, not just on or off.
- Numbers, dates and labels are shown the way the user will see them after saving.

The governing idea: an administrator should be able to predict the result **before**
pressing save.

---

## 2. Rules for new screens

1. **Tailwind first.** Build with utilities. Do not add a new stylesheet for a screen.
2. **Use the palette, not new colours.** Slate for structure, blue for primary action,
   emerald for success, amber for caution, red for danger. No new hex values.
3. **One primary action per section.** Secondary actions are outlined.
4. **Tabs, not mega-forms.** If a form has more than roughly three logical groups,
   split it into tabs.
5. **Preview beside the form** when a choice changes derived output (dates, labels,
   totals, permissions).
6. **Explain the consequence.** A setting without a consequence sentence is unfinished.
7. **Popups follow the project rules.** No backdrop close, fixed header and footer,
   only the body scrolls.
8. **Persist view state** (tab, filters, grouping) through `ViewStateService` when the
   screen is a list.
9. **Keyboard and labels.** Every input has a label; tabs use `role="tab"` and
   `aria-selected`; focus states stay visible.
10. **No new icon fonts.** Use the shared icon component where an icon is needed.

---

## 3. Known custom CSS to retire

The application carries several generations of bespoke CSS. None of it should be
extended; new work uses Tailwind. Removal is a later, separate task.

| Area | Where | What it is | Disposition |
| --- | --- | --- | --- |
| `.sw-*` | `src/styles.scss` | SWOT/targets design system | Keep until those screens are redesigned, then replace with utilities |
| `.v-*` | `src/styles.scss` | Visitors page styles | Replace when visitors moves into the new module |
| `.c-*` | `src/styles.scss` | Calendar/session surfaces | Replace as those screens are touched |
| `*.component.scss` | Many components | Component-scoped styling, often empty or near-empty | Delete when the component is next edited |
| Legacy financial shell | `financial-shell/` | Older layout styles | No new work; legacy screens are frozen |

Rules while the cleanup is pending:

- Do not add selectors to these blocks.
- Do not copy a legacy class into a new template.
- If a screen must be touched, migrate the styles it uses to Tailwind in the same
  change, and delete what becomes unused.

---

## 4. What was done on the settings screen

- Rebuilt `/admin/settings` as four tabs: General, Financial year, Programs, Front desk.
- Each tab is a left form with a right live preview.
- The financial-year preview shows the resolved label, the twelve-month span, the four
  quarter ranges and a month ribbon that recolours by quarter.
- The programs tab shows the resolution chain: tenant default, program override,
  effective period.
- The front-desk tab previews the reception check-in form with required fields marked.
- The client preview mirrors the backend maths (`calendar-preview.ts`), while the
  backend remains authoritative.

---

## 5. Backlog

- [ ] Replace `.sw-*` with Tailwind when the SWOT workspace is redesigned.
- [ ] Replace `.v-*` when visitors moves to the new module.
- [ ] Delete empty `*.component.scss` files during routine edits.
- [ ] Add a shared toggle component so switch markup is written once.
- [ ] Add a shared "preview card" wrapper used by settings-style screens.
- [ ] Audit focus states across legacy screens.
