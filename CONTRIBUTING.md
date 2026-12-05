# Contributing to `open-now-japan`

Thank you for helping improve `open-now-japan`! All contributions are licensed under **GPL-2.0-or-later** to remain compatible with WordPress.org plugin guidelines.

## Local Development

```bash
npm install
npm run build
```

Available scripts from `package.json`:

- `npm run start`: Watch mode build for block/editor assets
- `npm run build`: Production block build (`build/` + `blocks-manifest.php`)
- `npm run lint:js` / `npm run lint:css`: WordPress coding standards linting
- `npm run plugin-zip`: Build a clean distribution zip (respecting `.distignore`)

## Guidelines

1. Keep plugin PHP compatible with WordPress >= 6.5 and PHP >= 7.4 (as declared in `open-now-japan.php`).
2. Escape all dynamic output, sanitize/validate all saved options, and avoid external third-party runtime dependencies or tracking calls.
3. Never commit secrets, credentials, local environment paths, or `.zip` archives.
4. Keep `.md`, `.json`, `.js`, `.css`, and `.php` files UTF-8 (no BOM) with LF line endings.

## Submitting Changes

1. Open an issue or pull request describing the use case and reproduction steps.
2. Confirm `npm run build`, `npm run lint:js`, and `npm run lint:css` succeed before requesting review.
