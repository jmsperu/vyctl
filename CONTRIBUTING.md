# Contributing to VyCTL

Thank you for helping. Bug reports, fixes and new features are all welcome.

## Reporting a bug

Open a GitHub issue with:

- the VyCTL version or commit, and your VyOS version,
- what you did, what you expected, and what happened instead,
- any error from the browser console or `storage/logs/laravel.log` (remove passwords, keys and IP addresses).

Security problems go to security@xcobean.com instead, see [SECURITY.md](SECURITY.md).

## Suggesting a feature

Open an issue describing the problem you want solved before writing code, so we can agree the approach.

## Sending a change

1. Fork the repository and create a branch from `main`.
2. Set up the app as in the README "Local development" section.
3. Keep each pull request to one change. Add or update tests for what you change.
4. Run the tests and the build before you push:

   ```bash
   php artisan test
   npm run build
   ```

5. Open a pull request against `main` explaining what changed and why.

By sending a pull request you agree that your contribution is licensed under the
[Apache License 2.0](LICENSE), the same licence as the project.

## Code style

- PHP: follow the existing Laravel style (PSR-12). Run `./vendor/bin/pint` if it is installed.
- Vue: follow the style of the surrounding components.
- Use documentation IP ranges (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32) in examples.
