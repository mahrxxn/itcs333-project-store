// m5_admin page — uses apiFetch() and escapeHtml() from ../app.js
'use strict';

let categories = [];

function showMessage(text) {
  document.getElementById('message').textContent = text;
}

// Send JSON to the admin API and return { status, body }.
async function sendJson(method, path, data) {
  const res = await apiFetch(path, {
    method,
    headers: { 'Content-Type': 'application/json' },
    body: data ? JSON.stringify(data) : undefined,
  });
  if (!res) return null;
  return { status: res.status, body: await res.json() };
}

// Step 1: is the user logged in, and are they an admin?
async function checkAdmin() {
  const res = await apiFetch('/api/auth/me');
  const loginSection = document.getElementById('login-section');
  const adminArea = document.getElementById('admin-area');

  if (!res || res.status !== 200) {
    loginSection.classList.remove('hidden');
    adminArea.classList.add('hidden');
    return;
  }
  const user = await res.json();
  if (Number(user.is_admin) !== 1) {
    loginSection.classList.remove('hidden');
    adminArea.classList.add('hidden');
    showMessage('You are logged in as ' + user.username + ', but you are not an admin.');
    return;
  }
  loginSection.classList.add('hidden');
  adminArea.classList.remove('hidden');
  showMessage('Logged in as admin: ' + user.username);
  await loadCategories();
  loadProducts();
  loadSales();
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
  checkAdmin();
}

async function loadCategories() {
  const res = await apiFetch('/api/catalog/categories');
  if (!res || !res.ok) return;
  categories = (await res.json()).data;
  document.getElementById('category').innerHTML = categories
    .map((c) => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
}

function categoryName(id) {
  const c = categories.find((x) => x.id === id);
  return c ? c.name : id;
}

async function loadProducts() {
  const res = await apiFetch('/api/catalog/products');
  if (!res || !res.ok) return;
  const products = (await res.json()).data;
  document.getElementById('product-rows').innerHTML = products.map((p) => `
    <tr>
      <td>${p.id}</td>
      <td>${escapeHtml(p.name)}</td>
      <td>${escapeHtml(categoryName(p.category_id))}</td>
      <td>$${Number(p.price).toFixed(2)}</td>
      <td>${p.stock}</td>
      <td>
        <button data-action="edit" data-id="${p.id}" data-name="${escapeHtml(p.name)}"
          data-category="${p.category_id}" data-price="${p.price}" data-stock="${p.stock}">Edit</button>
        <button data-action="delete" data-id="${p.id}">Delete</button>
      </td>
    </tr>`).join('');
}

async function loadSales() {
  const res = await apiFetch('/api/admin/reports/sales');
  if (!res || !res.ok) return;
  const report = await res.json();
  document.getElementById('revenue').textContent = Number(report.revenue).toFixed(2);
  document.getElementById('sales-rows').innerHTML = report.data.length === 0
    ? '<tr><td colspan="4">No sales yet.</td></tr>'
    : report.data.map((s) => `
      <tr><td>${s.order_id}</td><td>${s.user_id}</td>
          <td>$${Number(s.total).toFixed(2)}</td><td>${escapeHtml(s.created_at)}</td></tr>`).join('');
}

function resetForm() {
  document.getElementById('product-form').reset();
  document.getElementById('product-id').value = '';
  document.getElementById('form-title').textContent = 'Add product';
  document.getElementById('save-btn').textContent = 'Add';
  document.getElementById('cancel-btn').classList.add('hidden');
}

// Add (POST) or save changes (PUT), depending on whether an id is set.
async function saveProduct(event) {
  event.preventDefault();
  const id = document.getElementById('product-id').value;
  const data = {
    name: document.getElementById('name').value,
    category_id: Number(document.getElementById('category').value),
    price: Number(document.getElementById('price').value),
    stock: Number(document.getElementById('stock').value),
  };
  const result = id
    ? await sendJson('PUT', '/api/admin/products/' + id, data)
    : await sendJson('POST', '/api/admin/products', data);
  if (!result) return;

  if (result.status === 200 || result.status === 201) {
    showMessage(id ? 'Product updated.' : 'Product added.');
    resetForm();
    loadProducts();
  } else if (result.status === 422) {
    showMessage('Please fix: ' + Object.keys(result.body.fields).join(', '));
  } else {
    showMessage('Error: ' + result.body.error);
  }
}

function startEdit(btn) {
  document.getElementById('product-id').value = btn.dataset.id;
  document.getElementById('name').value = btn.dataset.name;
  document.getElementById('category').value = btn.dataset.category;
  document.getElementById('price').value = btn.dataset.price;
  document.getElementById('stock').value = btn.dataset.stock;
  document.getElementById('form-title').textContent = 'Edit product #' + btn.dataset.id;
  document.getElementById('save-btn').textContent = 'Save';
  document.getElementById('cancel-btn').classList.remove('hidden');
}

async function deleteProduct(id) {
  const result = await sendJson('DELETE', '/api/admin/products/' + id);
  if (!result) return;
  if (result.status === 200) {
    showMessage('Product deleted.');
    loadProducts();
  } else if (result.status === 409) {
    showMessage('Cannot delete: this product is in a cart or an order.');
  } else {
    showMessage('Error: ' + result.body.error);
  }
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('login-form').addEventListener('submit', login);
  document.getElementById('product-form').addEventListener('submit', saveProduct);
  document.getElementById('cancel-btn').addEventListener('click', resetForm);
  document.getElementById('product-rows').addEventListener('click', (e) => {
    const btn = e.target;
    if (btn.dataset.action === 'edit') startEdit(btn);
    if (btn.dataset.action === 'delete') deleteProduct(btn.dataset.id);
  });
  checkAdmin();
});