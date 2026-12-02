# Field tests

Gate 1 (`ROADMAP.md`): the right verdict on 5 real store repositories, with zero false Blocked. One section per store.

**Gate 1: met on 2026-12-02.** 5 stores, 1 scan each and 23 `check` runs on real `composer.lock` changes. 0 false Blocked; 2 true Blocked (a lock built for the wrong PHP, store 1; a stale lock, store 5), each confirmed outside the tool. Each Git store runs on a fresh clone with the CLI from `main`, so only files in Git are seen, as in CI.

| # | Store | Magento | Runs | False Blocked | Result |
|---|---|---|---|---|---|
| 1 | thingstoall | Open Source 2.4.9 (Hyvä, Warden) | 1 scan, 5 checks, 1 replay | 0 | Pass |
| 2 | magekwik.com | Open Source 2.4.9 (Warden) | 1 scan, 6 checks | 0 | Pass |
| 3 | d89 demo (IDEA89) | Open Source 2.4.9 (Warden) | 1 scan, 6 checks | 0 | Pass |
| 4 | Local Magento 2 instance | Open Source 2.4.9 (Warden) | 1 scan | 0 | Pass |
| 5 | A client B2B store (name withheld) | Open Source 2.4.7-p10 (Warden) | 1 scan, 6 checks | 0 | Pass, 1 true Blocked |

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

## 2. magekwik.com (2026-12-02, CLI at 3fbcd2c)

Local repository, `master`, fresh clone. Warden `.env` is committed, so the stack is visible: PHP 8.4, MariaDB 11.4, OpenSearch 3.1, Composer 2, all marked `local`.

**`scan`: Review (correct).** `MK001` warning: MariaDB 11.4 is not supported by 2.4.9 (Adobe lists 12.3 only). `MK001` info: PHP 8.4 not supported (8.5 only), one level lower because Composer installs and the file is local. `MK001.imprecise` for `Composer 2`. `MK005` for 2 modules. All checked against Adobe's table.

**`check` on 6 lock changes:** Review every time. The 2.4.8-p3 to 2.4.9 upgrade commit shows the right introduced findings: `MK004.line-jump`, `MK004.requirements-delta`, and `MK001.unsupported` for MariaDB and PHP, because 2.4.9 raised both. The two security-patch commits and two module updates introduce nothing.

## 3. d89 demo store for IDEA89 (2026-12-02, CLI at 3fbcd2c)

GitHub repository, `master`, fresh clone. Warden `.env` is gitignored.

**`scan`: Review (correct):** no stack in Git (`MK001.no-stack`), the 2.4.9 data note. Its README still says 2.4.7-p3; the tool reads 2.4.9 from the lock, which is right.

**`check` on 6 lock changes** (installing and bumping `idea89/magento2-assistant` 1.3.0 to 1.7.0): Review, nothing introduced. Quiet on routine module updates, as it should be.

## 4. Local Magento 2 instance (2026-12-02, CLI at 3fbcd2c)

Not a Git repository, so the tool reads the folder, including the ignored Warden `.env`: PHP 8.4, MariaDB 11.4, OpenSearch 2.19, Redis 7.2, RabbitMQ 3.13, Varnish 7.5.

**`scan`: Review (correct).** Warnings: OpenSearch 2.19 (2.4.9 lists 3) and MariaDB 11.4 (lists 12.3). Info: PHP 8.4, RabbitMQ 3.13 (lists 4.3), Varnish 7.5 (lists 8), Composer 2 imprecise. All match Adobe's table. The Warden detector read every version key.

## 5. A client B2B store (2026-12-02, CLI at 3fbcd2c)

Bitbucket repository, `master`, fresh clone. Name withheld: client code. Warden `.env` is gitignored.

**`scan`: Review (correct):** no stack in Git; `MK005` for 6 modules; `MK006` info that 2.4.7 standard support ends on 31 May 2027 (checked against Adobe's end-of-support table).

**`check` on 6 lock changes, 2.4.6-p9 to 2.4.7-p10:**

- One commit is **Blocked**: `MK003.stale-hash`, `composer.lock` out of date with `composer.json`. Confirmed with `composer validate` on that commit's files: "The lock file is not up to date with the latest changes in composer.json". The parent commit and the later ones validate. A true Blocked.
- The 2.4.6-p13 to 2.4.7-p8 upgrade shows `MK004.line-jump`, `MK004.not-latest-patch`, `MK004.requirements-delta` and the `MK006` support note, all correct. The commit message named a different patch than the one locked; the tool reports what the lock says.
- The other four: Review with nothing introduced, or only the expected `MK004`/`MK005` notes.

## Lessons from stores 2 to 5

3. **Services Adobe dropped are silent.** 2.4.9's table lists Valkey and no Redis. A store on Redis 7.2 gets no message, because the 2026-12-02 decision treats a service missing from a release as "not listed". That is right for services a release predates (Valkey before 2.4.8), but not for one a newer release removed. Candidate: an `info` finding, "Adobe no longer lists Redis for 2.4.9; it lists Valkey 9".
4. **Lesson 1 again.** Three of five stores keep the stack only in a gitignored Warden `.env`, so every PR is Review until they commit `.magekwik-fitcheck.yml`. The `init` candidate in lesson 1 is the most useful change before launch.

Storyline for ads and videos: [video-stories.md](video-stories.md).
