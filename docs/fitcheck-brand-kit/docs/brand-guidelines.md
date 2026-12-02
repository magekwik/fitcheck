# FitCheck brand guidelines
**Product:** FitCheck  
**Endorsement:** by MageKwik  
**Parent brand:** MageKwik  
**Tagline:** Know before you deploy.

## Brand positioning
FitCheck is a developer quality and deployment-readiness product. It reviews code, identifies issues, reports findings, and helps teams decide whether a change is fit to deploy. The identity must remain broad enough for future security checks, dependency analysis, CI/CD integrations, team reporting, and SaaS dashboards.

## Logo concept
The primary symbol is a white checkmark inside a deep-navy rounded square, with a green lower-right motion accent. It represents a verified result and a confident release decision. The wordmark uses a clear two-part treatment: “Fit” in navy and “Check” in green. “by MageKwik” is a quiet endorsement, not a competing headline.

## Colour palette
| Token | Hex | Use |
|---|---|---|
| Navy | `#0B1F44` | Primary brand, headings, dark surfaces |
| Green | `#22C55E` | Positive states, highlights, primary accent |
| Light green | `#E6F7F0` | Soft backgrounds and success surfaces |
| Slate | `#64748B` | Secondary text and metadata |
| White | `#FFFFFF` | Main background and reversed logo |
| Failure red | `#EF4444` | Errors/failures only; never a general brand accent |

Suggested CSS variables:
```css
:root {
  --fitcheck-navy: #0B1F44;
  --fitcheck-green: #22C55E;
  --fitcheck-light-green: #E6F7F0;
  --fitcheck-slate: #64748B;
  --fitcheck-white: #FFFFFF;
  --fitcheck-failure: #EF4444;
}
```

## Typography
- Primary: **Inter** (variable font preferred).
- Fallback: `ui-sans-serif, system-ui, -apple-system, "Segoe UI", Arial, sans-serif`.
- Wordmark: bold/extra-bold, tight but readable.
- UI headings: 600–700; body: 400–500; labels: 500–600.
- Do not use condensed, script, serif, or novelty fonts.

## Logo variants
- `logos/fitcheck-horizontal.svg`: default website/header/marketing lockup.
- `logos/fitcheck-stacked.svg`: square-ish placements and social graphics.
- `logos/fitcheck-icon.svg`: product icon, favicon source, GitHub avatar.
- `logos/fitcheck-monochrome.svg`: single-colour contexts.
- `icons/`: raster app icons in common sizes.

## Clear space and minimum size
- Keep clear space around the mark equal to at least 20% of the icon width.
- Do not crowd the endorsement line.
- Horizontal lockup: aim for at least 220px wide digitally.
- Icon: aim for at least 24px; below 24px use a simplified check-only mark if needed.

## Backgrounds
- Preferred: white or very light neutral.
- Reversed: navy background with white wordmark and green accent.
- Avoid placing the logo on busy photographs, gradients with poor contrast, or green backgrounds where the green accent disappears.
- For dark backgrounds, use the icon and white wordmark; keep “Check” white if needed for contrast.

## Do
- Preserve proportions and spacing.
- Use the supplied SVGs wherever possible.
- Keep “by MageKwik” smaller and visually secondary.
- Use green for positive/approved states and red for failure states in product UI.
- Keep status labels explicit: PASS, FAIL, REVIEW REQUIRED.

## Don't
- Do not stretch, rotate, outline, bevel, or add shadows to the logo.
- Do not change the checkmark angle or accent shape.
- Do not use red as the primary FitCheck brand colour.
- Do not make the MageKwik endorsement larger than “FitCheck”.
- Do not imply a PASS result from colour alone; always include text or an icon label.

## Voice and messaging
- Primary tagline: **Know before you deploy.**
- Supporting line: **Review code, catch issues, and ship with confidence.**
- Tone: clear, technical, calm, evidence-led, and direct.
- Avoid hype such as “revolutionary”, “perfect code”, or guaranteed bug-free claims.

## Product status language
- PASS: checks completed and configured rules passed.
- FAIL: blocking issue found; deployment should be stopped.
- REVIEW REQUIRED: findings need human judgement or checks are incomplete.
- Never represent a missing or skipped check as PASS.

## Relationship to MageKwik
Use “FitCheck by MageKwik” on first/marketing-facing mentions. In compact product UI, “FitCheck” alone is acceptable. MageKwik remains the parent company brand; FitCheck should feel like a product in the MageKwik developer-tools family.
