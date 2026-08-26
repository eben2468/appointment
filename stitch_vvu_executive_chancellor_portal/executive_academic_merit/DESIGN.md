---
name: Executive Academic Merit
colors:
  surface: '#f7f9fc'
  surface-dim: '#d8dadd'
  surface-bright: '#f7f9fc'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#f2f4f7'
  surface-container: '#eceef1'
  surface-container-high: '#e6e8eb'
  surface-container-highest: '#e0e3e6'
  on-surface: '#191c1e'
  on-surface-variant: '#44474d'
  inverse-surface: '#2d3133'
  inverse-on-surface: '#eff1f4'
  outline: '#75777e'
  outline-variant: '#c4c6ce'
  surface-tint: '#4d5f7d'
  primary: '#000615'
  on-primary: '#ffffff'
  primary-container: '#0b1f3a'
  on-primary-container: '#7587a7'
  inverse-primary: '#b5c7ea'
  secondary: '#1e5cb5'
  on-secondary: '#ffffff'
  secondary-container: '#70a2ff'
  on-secondary-container: '#003779'
  tertiary: '#755b00'
  on-tertiary: '#ffffff'
  tertiary-container: '#cea72c'
  on-tertiary-container: '#503d00'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#d6e3ff'
  primary-fixed-dim: '#b5c7ea'
  on-primary-fixed: '#071c36'
  on-primary-fixed-variant: '#364764'
  secondary-fixed: '#d8e2ff'
  secondary-fixed-dim: '#adc7ff'
  on-secondary-fixed: '#001a41'
  on-secondary-fixed-variant: '#004493'
  tertiary-fixed: '#ffe08e'
  tertiary-fixed-dim: '#ecc246'
  on-tertiary-fixed: '#241a00'
  on-tertiary-fixed-variant: '#584400'
  background: '#f7f9fc'
  on-background: '#191c1e'
  surface-variant: '#e0e3e6'
typography:
  display-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 48px
    fontWeight: '700'
    lineHeight: 60px
    letterSpacing: -0.02em
  headline-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 32px
    fontWeight: '700'
    lineHeight: 40px
    letterSpacing: -0.02em
  headline-lg-mobile:
    fontFamily: Plus Jakarta Sans
    fontSize: 24px
    fontWeight: '700'
    lineHeight: 32px
  headline-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 32px
  title-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 20px
    fontWeight: '600'
    lineHeight: 28px
  body-lg:
    fontFamily: Plus Jakarta Sans
    fontSize: 18px
    fontWeight: '400'
    lineHeight: 28px
  body-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  label-md:
    fontFamily: Plus Jakarta Sans
    fontSize: 14px
    fontWeight: '500'
    lineHeight: 20px
  label-sm:
    fontFamily: Plus Jakarta Sans
    fontSize: 12px
    fontWeight: '600'
    lineHeight: 16px
    letterSpacing: 0.05em
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  base: 8px
  container-padding-desktop: 32px
  container-padding-mobile: 16px
  gutter: 24px
  stack-sm: 12px
  stack-md: 24px
  stack-lg: 48px
---

## Brand & Style

The design system is engineered for **Valley View University’s Executive Appointment Management System (EAMS)**. It targets a high-profile user base, including University Executives, Distinguished Faculty, and VIP Stakeholders. The personality is **Prestigious, Academic, and Executive**, demanding a UI that feels as stable as a physical institution yet as fluid as a modern digital tool.

The visual style is **Corporate / Modern** with a lean toward **Minimalism**. It emphasizes high-quality typography, generous whitespace, and a restrained use of the brand's metallic accents. The interface prioritizes clarity and functional elegance, ensuring that administrative complexity is masked by a calm, organized, and authoritative aesthetic.

## Colors

The palette is anchored by **Deep Navy (#0B1F3A)**, symbolizing institutional authority and trust. This is used for structural elements like sidebars and primary buttons. **Royal Blue (#1557B0)** serves as the functional driver for interactions, hover states, and active navigation indicators.

**Institutional Gold (#C9A227)** is our "prestige" accent. It must be used with extreme restraint—reserved for gold-tier status indicators, selected premium states, or subtle high-importance highlights (like a 'VIP' tag). 

Backgrounds utilize a cool, professional **Neutral (#F5F7FA)** to reduce eye strain, while surfaces remain pure **White (#FFFFFF)** to maintain a clean, crisp "paper" feel appropriate for academic administration.

## Typography

This design system utilizes **Plus Jakarta Sans** for its sophisticated, modern geometry and excellent legibility in professional contexts. The scale is built on a refined hierarchy that creates a clear sense of order.

- **Display & Headlines:** Use tight letter spacing (-0.02em) to create a more "editorial" and authoritative feel.
- **Body Text:** Standard weight is 400 for maximum readability. Use 16px as the baseline for all administrative data.
- **Labels:** Small labels (12px) should be uppercase with a 5% letter-spacing boost to distinguish them from standard body copy and metadata.

## Layout & Spacing

The layout follows a **Fixed-Fluid hybrid grid**. 
- **Sidebar:** Fixed at 280px to maintain a strong presence.
- **Main Content:** A 12-column fluid grid with a maximum content width of 1440px to ensure data density doesn't become overwhelming on ultra-wide monitors.
- **Rhythm:** An 8px linear scale governs all spacing. Administrative views should prioritize "White Space Dominance" to ensure that dense schedules and appointment lists feel airy and manageable.

**Breakpoints:**
- **Mobile (<768px):** Single column, 16px side margins.
- **Tablet (768px - 1024px):** 8-column grid, condensed sidebar (icons only).
- **Desktop (>1024px):** 12-column grid, 32px side margins.

## Elevation & Depth

To maintain an executive feel, this design system avoids heavy shadows. Instead, it uses **Tonal Layers** and **Subtle Ambient Shadows**.

- **Level 0 (Background):** #F5F7FA.
- **Level 1 (Cards/Surfaces):** #FFFFFF with a 1px border of #E4E7EC. No shadow.
- **Level 2 (Hover/Active):** A soft, diffused shadow: `0px 4px 12px rgba(11, 31, 58, 0.05)`.
- **Level 3 (Modals/Overlays):** A more pronounced shadow to indicate focus: `0px 12px 32px rgba(11, 31, 58, 0.12)`.

Thin 1px borders are the primary method of separation, creating a blueprint-like precision across the UI.

## Shapes

The design system uses a **Rounded** shape language to balance the "serious" nature of the navy palette with modern accessibility.

- **Standard Elements:** 8px (0.5rem) radius for buttons, input fields, and small cards.
- **Large Components:** 16px (1rem) for main dashboard containers or modal windows.
- **Pill Shapes:** Used exclusively for status badges and tags (e.g., "Confirmed") to distinguish them from actionable buttons.

## Components

### Buttons & Interaction
- **Primary:** Solid Navy (#0B1F3A) with white text. 8px radius.
- **Secondary:** Ghost style with Royal Blue (#1557B0) border and text.
- **Tertiary:** Text-only for low-priority actions, using Text Secondary (#667085).

### Status Badges
Badges use a "soft-fill" approach:
- **Pending:** Pale Amber background, Gold text.
- **Confirmed:** Pale Emerald background, Dark Green text.
- **Completed:** Pale Blue background, Royal Blue text.
- **Cancelled:** Pale Rose background, Dark Red text.

### Data Tables
Tables should be "clean-room" style: no vertical borders, 1px horizontal #E4E7EC borders only. Headers should be Label-Sm (Uppercase, bold) in Text Secondary color.

### Elegant Steppers
For multi-step appointment booking, use a horizontal stepper with thin 1px lines. Completed steps use a Royal Blue circle with a checkmark; active steps use a Navy circle; upcoming steps use a light grey stroke.

### Input Fields
Inputs use a 1px #E4E7EC border that transitions to Royal Blue on focus. Labels should be placed above the field in Label-Md weight.

### Professional Iconography
Use **Lucide-style** icons with a 1.5px or 2px stroke weight. Icons should be monochrome (Text Secondary) unless they are active or indicate a specific semantic state.