// m2_catalog page — uses apiFetch() and escapeHtml() from ../app.js
'use strict';

async function loadCategories() {
  const res = await apiFetch('/api/catalog/categories');
  if (!res || !res.ok) return;
  const body = await res.json();
  const select = document.getElementById('category');
  body.data.forEach((c) => {
    const opt = document.createElement('option');
    opt.value = c.id;
    opt.textContent = c.name;
    select.appendChild(opt);
  });
}

async function loadCatalog() {
  const categoryId = document.getElementById('category').value;
  const q = document.getElementById('search').value.trim();
  const params = new URLSearchParams();
  if (categoryId) params.set('category_id', categoryId);
  if (q) params.set('q', q);

  const res = await apiFetch('/api/catalog/products?' + params.toString());
  if (!res || !res.ok) return;
  const body = await res.json();
  const list = document.getElementById('catalog-list');

  if (body.data.length === 0) {
    list.innerHTML = '<p>No products found.</p>';
    return;
  }
  list.innerHTML = body.data.map((p) => `
    <div class="card">
      <h3>${escapeHtml(p.name)}</h3>
      <p class="price">$${Number(p.price).toFixed(2)}</p>
      <p>${p.stock > 0 ? p.stock + ' in stock' : 'Out of stock'}</p>
      <button data-id="${p.id}">Details</button>
      <button data-add="${p.id}" ${p.stock > 0 ? '' : 'disabled'}>Add to cart</button>
    </div>`).join('');
}

async function showDetail(id) {
  const res = await apiFetch('/api/catalog/products/' + encodeURIComponent(id));
  if (!res) return;
  const box = document.getElementById('detail');
  if (res.status === 404) {
    box.innerHTML = '<p>Product not found.</p>';
    return;
  }
  const p = await res.json();
  box.innerHTML = `
    <h3>${escapeHtml(p.name)}</h3>
    <p>Price: $${Number(p.price).toFixed(2)}</p>
    <p>Stock: ${p.stock}</p>
    <p>Category ID: ${p.category_id}</p>`;
}

// Add one of this product to the logged-in user's cart (m3_cart API).
async function addToCart(id) {
  const res = await apiFetch('/api/cart', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ product_id: Number(id), qty: 1 }),
  });
  if (!res) return; // cart module down: apiFetch already showed the banner
  const box = document.getElementById('detail');
  if (res.status === 201) {
    box.innerHTML = '<p>Added to your cart. <a href="../cart/index.html">View cart</a></p>';
  } else if (res.status === 401) {
    box.innerHTML = '<p>Please <a href="../auth/index.html">log in</a> to add items to your cart.</p>';
  } else {
    box.innerHTML = '<p>Could not add this item. Please try again.</p>';
  }
}

document.addEventListener('DOMContentLoaded', () => {
  loadCategories();
  loadCatalog();
  document.getElementById('category').addEventListener('change', loadCatalog);
  document.getElementById('search').addEventListener('input', loadCatalog);
  document.getElementById('catalog-list').addEventListener('click', (e) => {
    if (e.target.matches('button[data-id]')) showDetail(e.target.dataset.id);
    if (e.target.matches('button[data-add]')) addToCart(e.target.dataset.add);
  });
});