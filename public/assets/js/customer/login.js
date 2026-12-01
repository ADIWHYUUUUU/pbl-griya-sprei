/* =========================================
   1. ELEMEN DOM
   ========================================= */

const form = document.getElementById("loginForm");

const emailInput = document.getElementById("email");
const passwordInput = document.getElementById("password");

const emailField = document.getElementById("emailField");
const passwordField = document.getElementById("passwordField");

const passwordHint = document.getElementById("passwordHint");
const loginMessage = document.getElementById("loginMessage");

const clearEmailBtn = document.getElementById("clearEmail");
const toggleBtn = document.getElementById("togglePassword");
const submitButton = form.querySelector('button[type="submit"]');

const rememberBox = document.getElementById("remember");
let isSubmitting = false;
const blockedEmails = new Map();
let blockTimer;

rememberBox.addEventListener("change", () => {
  if (!rememberBox.checked) {
    localStorage.removeItem("userEmail");
  }
});

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function showLoginMessage(message) {
  loginMessage.textContent = message;
  loginMessage.classList.remove("flash-message--success");
  loginMessage.setAttribute("role", "alert");
  loginMessage.hidden = false;
}

function showSuccessMessage(message) {
  loginMessage.textContent = message;
  loginMessage.classList.add("flash-message--success");
  loginMessage.setAttribute("role", "status");
  loginMessage.hidden = false;
}

function clearLoginMessage() {
  loginMessage.textContent = "";
  loginMessage.classList.remove("flash-message--success");
  loginMessage.setAttribute("role", "alert");
  loginMessage.hidden = true;
}

function updateLoginBlock() {
  const email = emailInput.value.trim().toLowerCase();
  const blockedUntil = blockedEmails.get(email) || 0;
  const secondsLeft = Math.ceil((blockedUntil - Date.now()) / 1000);

  clearTimeout(blockTimer);
  submitButton.disabled = isSubmitting || secondsLeft > 0;

  if (secondsLeft <= 0) {
    blockedEmails.delete(email);
    if (loginMessage.querySelector('[role="timer"]')) {
      clearLoginMessage();
    }
    return;
  }

  let countdown = loginMessage.querySelector('[role="timer"]');
  if (!countdown) {
    showLoginMessage("Login diblokir sementara setelah 5 kali percobaan gagal. Coba lagi dalam ");
    countdown = document.createElement("span");
    countdown.setAttribute("role", "timer");
    loginMessage.append(countdown);
  }

  const minutes = Math.floor(secondsLeft / 60);
  const seconds = secondsLeft % 60;
  const remaining = minutes === 0 ? `${seconds} detik` : `${minutes} menit`;
  countdown.textContent = minutes > 0 && seconds > 0
    ? `${remaining} ${seconds} detik.`
    : `${remaining}.`;
  blockTimer = setTimeout(updateLoginBlock, 1000);
}

/* =========================================
   2. VALIDASI
   ========================================= */

function validateEmail() {
  const valid = EMAIL_PATTERN.test(emailInput.value.trim());

  emailField.classList.toggle("field--error", !valid);

  return valid;
}

function validatePassword() {
  const valid = passwordInput.value !== "";

  passwordField.classList.toggle("field--error", !valid);
  passwordHint.hidden = valid;

  return valid;
}

/* =========================================
   3. FITUR INPUT
   ========================================= */

// Tombol hapus email
emailInput.addEventListener("input", () => {
  clearLoginMessage();
  updateLoginBlock();
  clearEmailBtn.hidden = emailInput.value === "";

  if (emailField.classList.contains("field--error")) {
    validateEmail();
  }
});

clearEmailBtn.addEventListener("click", () => {
  emailInput.value = "";
  emailInput.dispatchEvent(new Event("input"));

  emailInput.focus();
});

// Tombol tampilkan / sembunyikan password
toggleBtn.addEventListener("click", () => {
  const isHidden = passwordInput.type === "password";

  passwordInput.type = isHidden ? "text" : "password";

  toggleBtn.setAttribute(
    "aria-label",
    isHidden ? "Sembunyikan kata sandi" : "Tampilkan kata sandi",
  );

  toggleBtn.style.color = isHidden ? "var(--green)" : "";
});

passwordInput.addEventListener("input", () => {
  if (!loginMessage.querySelector('[role="timer"]')) {
    clearLoginMessage();
  }

  if (passwordField.classList.contains("field--error")) {
    validatePassword();
  }
});

emailInput.addEventListener("blur", () => {
  if (emailInput.value !== "") {
    validateEmail();
  }
});

/* =========================================
   4. SUBMIT LOGIN
   ========================================= */

form.addEventListener("submit", async (e) => {
  e.preventDefault();
  updateLoginBlock();
  if (submitButton.disabled) {
    return;
  }

  const emailOk = validateEmail();
  const passwordOk = validatePassword();

  if (!emailOk || !passwordOk) {
    return;
  }

  const email = emailInput.value.trim();
  const password = passwordInput.value;

  const formData = new FormData();

  formData.append("email", email);
  formData.append("password", password);

  isSubmitting = true;
  submitButton.disabled = true;

  try {
    const response = await fetch("/?action=customer-login", {
      method: "POST",
      body: formData,
    });

    const result = await response.json();

    // Login gagal
    if (!result.success) {
      isSubmitting = false;
      if (response.status === 429 && Number.isInteger(result.retry_after) && result.retry_after > 0) {
        blockedEmails.set(email.toLowerCase(), Date.now() + result.retry_after * 1000);
      } else {
        showLoginMessage(result.message || "Email atau kata sandi salah.");
      }
      updateLoginBlock();
      return;
    }

    // Fitur ingat email
    if (rememberBox.checked) {
      localStorage.setItem("userEmail", email);
    } else {
      localStorage.removeItem("userEmail");
    }

    // Redirect mengikuti AuthController
    window.location.href = result.redirect;
  } catch (error) {
    console.error("ERROR LOGIN:", error);

    showLoginMessage("Terjadi kesalahan saat login. Silakan coba lagi.");
    isSubmitting = false;
    updateLoginBlock();
  }
});

/* =========================================
   5. FITUR INGAT SAYA
   ========================================= */

const savedEmail = localStorage.getItem("userEmail");

if (savedEmail) {
  emailInput.value = savedEmail;

  clearEmailBtn.hidden = false;

  rememberBox.checked = true;
}

const registrationSuccessMessage = sessionStorage.getItem(
  "registrationSuccessMessage",
);

if (registrationSuccessMessage) {
  sessionStorage.removeItem("registrationSuccessMessage");
  showSuccessMessage(registrationSuccessMessage);
}
