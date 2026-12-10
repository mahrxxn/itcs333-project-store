const cartSummary = document.getElementById("cart-summary");
const cartTotal = document.getElementById("cart-total");
const checkoutBtn = document.getElementById("checkout-btn");
const message = document.getElementById("message");
const orderList = document.getElementById("order-list");
const orderDetails = document.getElementById("order-details");
const detailsContent = document.getElementById("details-content");

async function loadCart() {
    checkoutBtn.disabled = true;

    const response = await apiFetch("/api/cart");

    if (!response) {
        return;
    }

    if (response.status === 401) {
        message.textContent = "Please log in first.";
        return;
    }

    if (!response.ok) {
        message.textContent = "Unable to load cart.";
        return;
    }

    const result = await response.json();

    cartSummary.innerHTML = "";
    cartTotal.textContent = Number(result.total).toFixed(2);

    if (result.data.length === 0) {
        cartSummary.textContent = "Your cart is empty.";
        return;
    }

    for (const item of result.data) {
        const p = document.createElement("p");

        p.textContent = "Product #" + item.product_id +
            " | Quantity: " + item.qty +
            " | Subtotal: $" + Number(item.subtotal).toFixed(2);

        cartSummary.appendChild(p);
    }

    checkoutBtn.disabled = false;
}

async function loadOrders() {
    const response = await apiFetch("/api/orders");

    if (!response) {
        return;
    }

    if (response.status === 401) {
        message.textContent = "Please log in first.";
        return;
    }

    if (!response.ok) {
        message.textContent = "Unable to load orders.";
        return;
    }

    const result = await response.json();

    orderList.innerHTML = "";

    if (result.data.length === 0) {
        const row = orderList.insertRow();
        const cell = row.insertCell();
        cell.colSpan = 4;
        cell.textContent = "No orders yet.";
        return;
    }

    for (const order of result.data) {
        const row = orderList.insertRow();

        row.insertCell().textContent = order.id;
        row.insertCell().textContent = order.created_at;
        row.insertCell().textContent =
            "$" + Number(order.total).toFixed(2);

        const cell = row.insertCell();
        const button = document.createElement("button");

        button.textContent = "View Details";
        button.onclick = function () {
            viewOrder(order.id);
        };

        cell.appendChild(button);
    }
}

function displayOrder(order) {
    orderDetails.hidden = false;
    detailsContent.innerHTML = "";

    const heading = document.createElement("h3");
    heading.textContent = "Order #" + order.id;
    detailsContent.appendChild(heading);

    const date = document.createElement("p");
    date.textContent = "Date: " + order.created_at;
    detailsContent.appendChild(date);

    for (const item of order.items) {
        const p = document.createElement("p");

        p.textContent = "Product #" + item.product_id +
            " | Quantity: " + item.qty +
            " | Unit Price: $" + Number(item.unit_price).toFixed(2);

        detailsContent.appendChild(p);
    }

    const total = document.createElement("p");
    total.textContent = "Total: $" + Number(order.total).toFixed(2);
    detailsContent.appendChild(total);
}

async function viewOrder(id) {
    const response = await apiFetch("/api/orders/" + id);

    if (!response) {
        return;
    }

    if (response.ok) {
        const order = await response.json();
        displayOrder(order);
    } else {
        message.textContent = "Unable to view this order.";
    }
}

async function checkout() {
    checkoutBtn.disabled = true;
    message.textContent = "";

    const response = await apiFetch("/api/orders", {
        method: "POST"
    });

    if (!response) {
        checkoutBtn.disabled = false;
        return;
    }

    const result = await response.json();

    if (response.status === 201) {
        message.textContent = "Order placed successfully!";
        message.style.color = "green";

        displayOrder(result);
        await loadCart();
        await loadOrders();
    } else {
        message.style.color = "red";

        if (result.error === "CART_EMPTY") {
            message.textContent = "Your cart is empty.";
        } else if (result.error === "INSUFFICIENT_STOCK") {
            message.textContent = "Insufficient stock for product #" +
                result.product_id;
        } else if (result.error === "AUTH_REQUIRED") {
            message.textContent = "Please log in first.";
        } else {
            message.textContent = "Unable to place order.";
        }

        await loadCart();
    }
}

checkoutBtn.addEventListener("click", checkout);

loadCart();
loadOrders();