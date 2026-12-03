# Social images

Launch images for MageKwik FitCheck, exported at 2x. All data in them is real: the demo pull request (Renovate moving MariaDB from 10.6.21 to 11.6 on Magento 2.4.7-p3, blocked by MK001) and the field test numbers from [field-tests.md](../field-tests.md).

| File | Size (1x) | Use |
| --- | --- | --- |
| `fitcheck-linkedin-1200x627.png` | 1200 x 627 | LinkedIn post |
| `fitcheck-x-1600x900.png` | 1600 x 900 | X, Bluesky, Reddit |
| `fitcheck-link-preview-1200x630.png` | 1200 x 630 | Open Graph link preview |
| `fitcheck-carousel-1.png` to `-4.png` | 1080 x 1350 | LinkedIn or Instagram carousel: the problem, the verdict, what it catches, field tests |

Post copy for each platform, for store owners and for developers: [posts.md](posts.md).

## Editing

`source/social.html` holds every image as one HTML block (`#hero-li`, `#hero-x`, `#og`, `#s1` to `#s4`). Serve the folder (`python3 -m http.server` from `source/`), open it in a browser, and screenshot each block at device scale 2, for example with Playwright's `locator('#s1').screenshot()`.

Rules for any new image: real data only, no em dashes, "MageKwik" spelling, green only for Safe and the brand, red for Blocked, and no GitLab or Atlassian logos (names only).
