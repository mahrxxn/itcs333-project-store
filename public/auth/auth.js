const message = document.getElementById("message");
const currentUser = document.getElementById("currentUser");
const logoutButton = document.getElementById("logoutButton");

document.getElementById("registerForm").addEventListener("submit", async function(event) {
    event.preventDefault();

    const username = document.getElementById("registerUsername").value;
    const password = document.getElementById("registerPassword").value;

    const response = await fetch("/api/auth/register", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({username, password})
    });

    const data = await response.json();

    if (response.ok) {
        message.textContent = "Account created successfully.";
        this.reset();
    } else {
        message.textContent = data.error;
    }
});

document.getElementById("loginForm").addEventListener("submit", async function(event) {
    event.preventDefault();

    const username = document.getElementById("loginUsername").value;
    const password = document.getElementById("loginPassword").value;

    const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({username, password})
    });

    const data = await response.json();

    if (response.ok) {
        message.textContent = "Login successful.";
        this.reset();
        checkUser();
    } else {
        message.textContent = data.error;
    }
});

logoutButton.addEventListener("click", async function() {
    const response = await fetch("/api/auth/logout", {
        method: "POST"
    });

    if (response.ok) {
        message.textContent = "Logged out successfully.";
        checkUser();
    }
});

async function checkUser() {
    const response = await fetch("/api/auth/me");

    if (response.ok) {
        const data = await response.json();
        currentUser.textContent = "Welcome, " + data.username;
        logoutButton.hidden = false;
    } else {
        currentUser.textContent = "Not logged in.";
        logoutButton.hidden = true;
    }
}

checkUser();
