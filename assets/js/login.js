// ─── Particles ──────────────────────────────────────────────
function createParticles() {
  const container = document.getElementById("particles");
  if (!container) return;

  const colors = [
    "rgba(76,175,120,.3)",
    "rgba(45,122,79,.4)",
    "rgba(168,230,193,.2)",
    "rgba(76,175,120,.15)",
  ];

  for (let i = 0; i < 25; i++) {
    const p = document.createElement("div");
    p.className = "particle";
    const size = 2 + Math.random() * 4;
    p.style.cssText = `
      width: ${size}px;
      height: ${size}px;
      background: ${colors[Math.floor(Math.random() * colors.length)]};
      left: ${Math.random() * 100}%;
      bottom: -10px;
      animation-duration: ${8 + Math.random() * 14}s;
      animation-delay: ${Math.random() * 10}s;
    `;
    container.appendChild(p);
  }
}

// ─── Password Toggle ────────────────────────────────────────
function togglePassword() {
  const pw = document.getElementById("password");
  const btn = document.getElementById("pw-toggle-btn");
  if (!pw || !btn) return;

  if (pw.type === "password") {
    pw.type = "text";
    btn.textContent = "🙈";
  } else {
    pw.type = "password";
    btn.textContent = "👁️";
  }
}

window.addEventListener("load", () => {
  createParticles();

  const form = document.getElementById("login-form");
  const btn = document.getElementById("btn-login");
  const username = document.getElementById("username");
  const password = document.getElementById("password");
  const errorEl = document.getElementById("error-msg");

  if (username) username.focus();

  if (!form || !btn || !username || !password) return;

  form.addEventListener("submit", (e) => {
    const userValue = username.value.trim();
    const passValue = password.value;

    if (errorEl) errorEl.classList.remove("show");

    if (!userValue || !passValue) {
      e.preventDefault();
      if (errorEl) {
        const text = document.getElementById("error-text");
        if (text) text.textContent = "Username dan password wajib diisi!";
        errorEl.classList.add("show");
      }
      return;
    }

    btn.classList.add("loading");
  });
});
    
