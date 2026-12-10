// m3_cart page — uses apiFetch() and escapeHtml() from ../app.js
'use strict';

let productNames = {}; // product id -> name (from the catalog module)

function showMessage(text) {
  document.getElementById('message').textContent = text;
}

// Send JSON and return { status, body }, or null if the server is unreachable.
async function sendJson(method, path, data) {
  const res = await apiFetch(path, {
    method,
    headers: { 'Content-Type': 'application/json' },
    body: data ? JSON.stringify(data) : undefined,
  });
  if (!res) return null;
  return { status: res.status, body: await res.json() };
}

async function loadProductNames() {
  const res = await apiFetch('/api/catalog/products');
  if (!res || !res.ok) return; // catalog down: we just show product ids
  (await res.json()).data.forEach((p) => { productNames[p.id] = p.name; });
}

async function loadCart() {
  const res = await apiFetch('/api/cart');
  if (!res) return;

  const loginSection = document.getElementById('login-section');
  const cartSection = document.getElementById('cart-section');
  if (res.status === 401) {          // not logged in
    loginSection.classList.remove('hidden');
    cartSection.classList.add('hidden');
    return;
  }
  loginSection.classList.add('hidden');
  cartSection.classList.remove('hidden');

  const cart = await res.json();
  const rows = document.getElementById('cart-rows');
  if (cart.data.length === 0) {
    rows.innerHTML = '<tr><td colspan="5">Your cart is empty.</td></tr>';
  } else {
    rows.innerHTML = cart.data.map((line) => `
      <tr>
        <td>${escapeHtml(productNames[line.product_id] || 'Product #' + line.product_id)}</td>
        <td>$${Number(line.unit_price).toFixed(2)}</td>
        <td><input type="number" min="1" value="${line.qty}" data-id="${line.id}"></td>
        <td>$${Number(line.subtotal).toFixed(2)}</td>
        <td><button data-remove="${line.id}">Remove</button></td>
      </tr>`).join('');
  }
  document.getElementById('cart-total').textContent = Number(cart.total).toFixed(2);
}

async function changeQty(input) {
  const qty = Number(input.value);
  if (!Number.isInteger(qty) || qty < 1) {
    showMessage('Quantity must be 1 or more.');
    loadCart();
    return;
  }
  const result = await sendJson('PATCH', '/api/cart/' + input.dataset.id, { qty });
  if (result && result.status === 200) showMessage('Quantity updated.');
  loadCart();
}

async function removeLine(id) {
  const result = await sendJson('DELETE', '/api/cart/' + id);
  if (result && result.status === 200) showMessage('Item removed.');
  loadCart();
}

async function login(event) {
  event.preventDefault();
  const result = await sendJson('POST', '/api/auth/login', {
    username: document.getElementById('login-username').value,
    password: document.getElementById('login-password').value,
  });
  if (!result) return;
  if (result.status !== 200) {
    showMessage('Wrong username or password.');
    return;
  }
  showMessage('');
  loadCart();
}

document.addEventListener('DOMContentLoaded', async () => {
  document.getElementById('login-form').addEventListener('submit', login);
  document.getElementById('cart-rows').addEventListener('change', (e) => {
    if (e.target.dataset.id) changeQty(e.target);
  });
  document.getElementById('cart-rows').addEventListener('click', (e) => {
    if (e.target.dataset.remove) removeLine(e.target.dataset.remove);
  });
  await loadProductNames();
  loadCart();
});