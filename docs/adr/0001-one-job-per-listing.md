# One job per listing instead of a queue of changes

eBay only needs to know the current stock, not how it got there. So each listing has a single `sync_job` row, and a revision number that goes up with every change. A sync sends the latest state and is complete only if the revision has not moved on in the meantime.

With a queue of separate changes, an old change that is retried late could overwrite a newer one, and a busy product would use up eBay's daily call limit. The price is that intermediate values are never sent, and the table does not show the history of stock changes.
