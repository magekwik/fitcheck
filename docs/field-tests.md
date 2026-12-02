# Field tests

Gate 1 (`ROADMAP.md`): the right verdict on 5 real store repositories, with zero false Blocked. One section per store. Each run uses the CLI from `main` on a fresh clone, so only files in Git are seen, as in CI.

| # | Store | Magento | Runs | False Blocked | Result |
|---|---|---|---|---|---|
| 1 | thingstoall | Open Source 2.4.9 (Hyvä, Warden) | 1 scan, 5 checks, 1 replay | 0 | Pass |
| 2 | | | | | |
| 3 | | | | | |
| 4 | | | | | |
| 5 | | | | | |

## 1. thingstoall (2026-12-02, CLI at 83d562a)

Private repository. The Magento project is in `magento/`, not the repository root; Hyvä theme, custom Magekwik modules in `app/code`, Stripe and Mollie. Local stack is Warden, whose `.env` is gitignored because it also holds an API token.

**`scan` on `main`: Review (correct).**

- `MK001` warning: no PHP runtime found. Right: the only stack file, the Warden `.env`, is not in Git, so CI cannot see it.
- `MK005` info: `hyva-themes/magento2-mollie-theme-bundle`, `stripe/module-payments` and `stripe/module-tax` declare no `magento/*` requirement. Checked in `composer.lock`: correct.
- `DATA` info: 2.4.9 values not yet checked by hand.

**`check` on the 5 commits that changed `composer.lock`** (`--base-ref=<commit>^ -d magento`): Review every time, never Blocked. The two commits that added the Hyvä Mollie bundle and the Stripe modules show their `MK005` note as introduced; the other three say "This change introduces no new problems". Base-ref reading works with the store in a subdirectory.

**Replay of a real bug.** `endroid/qr-code` 6.2.0 (requires `php ^8.5`) was in the lock from the first Magento commit; three days later a commit pinned it below 6.2 because the lock did not install on PHP 8.4. It was found by hand. Running `scan` on the lock before that fix, with `php: "8.4"` declared in `.magekwik-fitcheck.yml`, gives **Blocked**: `MK002` names `endroid/qr-code 6.2.0 (php ^8.5)`. A true positive the tool would have caught from the first commit. With the fix and the same config, `check` says Review ("This change introduces no new problems"), not Safe, because of the warning below.

The same run gives an `MK001` warning that PHP 8.4 is not supported by 2.4.9. Checked against Adobe's source table (`system-requirements-table.md`, 2026-12-02): 2.4.9 lists PHP 8.5 only. Correct, and worth acting on for this store.

**Lessons**

1. With the stack only in a gitignored Warden `.env`, every PR is Review. That is rule 1 working, but it is noise until the store commits `.magekwik-fitcheck.yml`. `init` cannot prefill it here because it reads only files in Git. Candidate: let `init`, which runs on a developer's machine, read the version keys (never other values) from a local, ignored Warden or DDEV config and write them into the config it creates.
2. Stores kept in a subdirectory work with `--working-dir`, and all three wrappers already take it (`working-directory`, or `WORKING_DIR` on Bitbucket). Nothing to change.

Storyline for ads and videos: [video-stories.md](video-stories.md).
