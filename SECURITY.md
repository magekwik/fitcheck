# Security policy

## Supported versions

Security fixes go into the latest release of the current major version (`1.x`). Use `ghcr.io/magekwik/fitcheck:1`, `magekwik/fitcheck@v1`, the GitLab component `@1` or the Bitbucket pipe `:1` to receive them automatically.

## Reporting a vulnerability

Email **support@magekwik.com** with "FitCheck security" in the subject. Please do not open a public issue for a security problem.

Include the version (`magekwik-fitcheck --version`), what you found and how to reproduce it. You will get a reply within 3 working days, and a fix or a plan within 14 days for confirmed issues. You will be credited in the changelog unless you ask not to be.

## What FitCheck does with your code

FitCheck reads files in your repository inside your own CI runner. It never uploads source code, never runs `composer install`, never boots Magento and never executes code from your repository. Its only network calls are optional and listed in the [usage reference](docs/usage.md#privacy); `--offline` turns all of them off.
