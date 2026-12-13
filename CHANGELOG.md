# Changelog

## Unreleased

- X Articles: `posts->create(['article' => ['title' => …, 'cover' => …], 'text' => …])` publishes the text (Markdown) as a long-form post on X. A part's `article` does the same, for `posts->update()` and `overrides`.
- `Post->kind` can be `article`; `Part` has `article` (the new `Article` model); `NetworkInfo` has `articles` and `documents`; an account's `x` has `allowsArticles`.

## 0.1.0

First release: posts (create, list, get, update, cancel, retry, delete), media and video uploads, accounts, networks, posting slots, settings, login links. Typed readonly response objects, typed exceptions, safe retries with idempotency keys, auto-paging with `listAll()`, and `updatedSince` to catch every post that changed since you last checked.
