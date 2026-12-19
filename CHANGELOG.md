# Changelog

## Unreleased

## 0.1.0 (2026-12-19)

- Introduce the Sunrice Commerce admin assistant with streaming replies, provider fallbacks, permission checks, change history and Undo for supported edits.
- Record topic-check usage before starting the main reply. Skip that reply if the check exhausts the admin's daily or the store's monthly token allowance. Concurrent or in-flight requests may still exceed those limits.
- Verify that an interrupted Undo can be retried after backup storage recovers and that a repeated Undo leaves later edits intact.

Follow the [installation guide](README.md#install) for migrations, provider configuration and admin assets.
