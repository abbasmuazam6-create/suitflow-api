# Offline sync (representatives): decisions and plan

Decided with the owner on 2026-12-11.

## Decisions

1. Offline is for the important things only: recording a sale, recording a
   recovery (and a sale return), plus reading stock, customers and products.
2. A queued record the server refuses (a suit sold elsewhere, a customer who
   owes nothing) is kept on the phone, marked **Failed** with the server's
   reason, and the person can delete it (or fix and retry).
3. The stock, customer and product lists are kept on the phone and refreshed
   live all day while there is signal.
4. Credit sales are allowed offline; the server checks them on upload.
5. Only representatives get the offline queue.
6. Receipts print offline from the phone's own data.

## Plan

1. Drift database in the app: cached lists (products, customers, stock the
   representative holds) with a last-refreshed time, and an outbox table
   (`client_uuid`, path, body, state `waiting | sending | failed`, error, time).
2. Background refresh of the cached lists while online (on open, on regaining
   signal, then every few minutes), using `GET /sync/pull?since=`.
3. Saving a sale or recovery while offline writes to the outbox and shows it in
   the list as "Waiting to upload"; the existing `client_uuid` makes a retry safe.
4. Outbox runner: uploads in order when signal returns; a 422 or 409 turns the
   item into **Failed** with the reason; network errors keep it waiting.
5. Failed items: a banner on Home, a list with the reason, delete and retry.
6. Receipt printing reads the outbox record, so it works before upload.
7. Tests: outbox ordering, failure handling, delete, duplicate-safe retry.
