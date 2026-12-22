'use strict';

const REFRESH_MILLISECONDS = 5000;
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const message = document.querySelector('#message');

async function request(path, options = {}) {
    const response = await fetch(path, options);
    const data = await response.json();

    if (!response.ok) {
        throw new Error(data.error);
    }

    return data.listings;
}

function post(path, body = {}) {
    return request(path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify(body),
    });
}

function show(listings) {
    for (const listing of listings) {
        const row = document.querySelector(`tr[data-id="${listing.id}"]`);
        if (row === null) {
            location.reload(); // A listing was added since the page was loaded.
            return;
        }

        const field = (name) => row.querySelector(`[data-field="${name}"]`);
        field('price').textContent = listing.price;
        field('ebayListingId').textContent = listing.ebayListingId ?? 'Not created yet';
        field('managingApi').textContent = listing.managingApi;
        field('status').textContent = listing.status;
        field('status').dataset.status = listing.status;
        field('nextAttemptAt').textContent = listing.nextAttemptAt ? `next try ${listing.nextAttemptAt} UTC` : '';
        field('lastError').textContent = listing.lastError ?? '';
        row.querySelector('.retry').hidden = listing.status !== 'parked';

        // Leave the number alone while someone is changing it.
        const input = row.querySelector('input');
        if (input.value === input.defaultValue) {
            input.value = input.defaultValue = listing.quantity;
        }
    }
}

async function run(action, success) {
    try {
        show(await action());
        message.textContent = success;
    } catch (error) {
        message.textContent = error.message;
    }
}

document.addEventListener('submit', (event) => {
    event.preventDefault();
    const { sku } = event.target.closest('tr').dataset;
    const input = event.target.elements.quantity;

    run(async () => {
        const listings = await post(`/api/products/${encodeURIComponent(sku)}/stock`, { quantity: input.valueAsNumber });
        input.defaultValue = input.value;
        return listings;
    }, `${sku} saved. The next sync sends it to eBay.`);
});

document.addEventListener('click', (event) => {
    if (event.target.matches('.retry')) {
        const { id, sku } = event.target.closest('tr').dataset;
        run(() => post(`/api/listings/${id}/retry`), `${sku} will be tried again.`);
    }
});

setInterval(() => {
    request('/api/listings').then(show).catch(() => {
        message.textContent = 'Could not refresh. Trying again.';
    });
}, REFRESH_MILLISECONDS);
