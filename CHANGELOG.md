# Changelog

## 0.1.0 (2026-12-11)

- First version: `html()` and `view()` builders for every API option, `render()`, `usage()`, typed exceptions for each error code, optional retries for `503` and `429 rate_limited`, and a Laravel service provider, facade and config file. Requests in Laravel go through its HTTP client, so `Http::fake()` covers them.
