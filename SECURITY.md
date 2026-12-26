# Security policy

## Reporting a vulnerability

Please do not report security problems in public GitHub issues, discussions or pull requests.

Report privately in either of these ways:

- **Email** both **cert@cert.ke** and **info@xcobean.co.ke** (Xcobean Systems Limited, the project owner).
- **GitHub private vulnerability reporting**: open the repository's
  [Security tab](https://github.com/jmsperu/vyctl/security) and choose "Report a vulnerability".

Please include:

- what you found and where (file, route or screen),
- the steps to reproduce it,
- the version or commit you tested,
- what an attacker could do with it.

If you want to send the details encrypted, say so in a first short email and we will agree a method.

## What happens next

| Step | Target |
|---|---|
| Acknowledge your report | within 3 working days |
| Confirm the problem and agree a fix date with you | within 14 days |
| Release a fix | within 60 days for medium, high and critical problems, sooner for critical ones |
| Publish an advisory and credit you | with the fix release |

We will keep you informed while we work on it. We credit reporters in the release notes and the GitHub
security advisory unless you ask us not to. Fixed vulnerabilities are listed in [CHANGELOG.md](CHANGELOG.md),
with their CVE identifier where one exists.

## Supported versions

Security fixes go into the `main` branch and the next release. Please check the latest release before
reporting.

| Version | Supported |
|---|---|
| `main` and the latest 1.x release | Yes |
| older releases | No |

## Scope

In scope: the VyCTL application code in this repository and its shipped configuration (Docker, nginx,
deploy script, terminal server).

Out of scope: VyOS itself (please report to the VyOS project), and problems that need an attacker who
already has admin access to VyCTL or to the router.

## Safe harbour

We will not take legal action against anyone who reports a problem in good faith, follows this policy,
avoids harming users and data, and gives us reasonable time to fix it before telling others.
