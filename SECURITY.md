# Security policy

## Reporting a vulnerability

Please do not report security problems in public GitHub issues.

Email **security@xcobean.com** with:

- what you found and where (file, route or screen),
- the steps to reproduce it,
- the version or commit you tested,
- what an attacker could do with it.

You will get an acknowledgement within 3 working days. We aim to confirm the problem and agree a fix date
within 14 days, and to release a fix within 90 days of your report. We will credit you in the release notes
unless you ask us not to.

## Supported versions

Security fixes go into the latest release only. Please upgrade before reporting.

| Version | Supported |
|---|---|
| 1.x (latest) | Yes |
| older | No |

## Scope

In scope: the VyCTL application code in this repository and its shipped configuration (Docker, nginx, deploy
script). Out of scope: VyOS itself (report to the VyOS project), and problems that need an attacker who
already has admin access to VyCTL or to the router.
