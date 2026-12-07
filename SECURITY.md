# Security Policy

## Supported versions

Security fixes are released for the latest minor version only.

| Version | Supported |
| ------- | --------- |
| 1.4.x   | Yes       |
| < 1.4   | No        |

## Reporting a vulnerability

**Please do not open a public issue for security problems.**

Report it privately in one of these ways:

- Email **info@siberfx.com** with the subject `codelab-stats security`.
- Use GitHub's [private vulnerability reporting](https://github.com/siberfx/codelabs-analytics/security/advisories/new).

Please include:

- the package version, and the Laravel and PHP versions you use,
- what an attacker can do, and the steps to reproduce it,
- any proof of concept, logs or config (with API keys removed).

## What happens next

| Step                             | Target time               |
| -------------------------------- | ------------------------- |
| We confirm we got your report    | 3 working days            |
| We confirm or reject the problem | 10 working days           |
| Fix released (high severity)     | 30 days from confirmation |

We keep you updated as we go and tell you before the fix is released.

## Disclosure

We follow coordinated disclosure. Once a fixed version is out, we publish a GitHub security advisory
and a CHANGELOG entry, and credit you unless you'd rather stay anonymous. Please keep the details
private until then, or for 90 days after your report, whichever comes first.

## Scope

In scope: this package's code, its default configuration and its JSON routes.

Out of scope: the CodeLabs Analytics service itself (report those to CodeLabs), and problems that
need an attacker to already control your server, `.env` file or config.

## Hardening

See the "Production checklist" in the [README](README.md) for how to run the package safely.
