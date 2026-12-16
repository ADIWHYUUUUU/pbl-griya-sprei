const registerForm = document.getElementById("registerForm");
const namaInput = document.getElementById("nama");
const clearNamaButton = document.getElementById("clearNama");
const emailInput = document.getElementById("email");
const clearEmailButton = document.getElementById("clearEmail");
const noHpInput = document.getElementById("no_hp");
const registerError = document.getElementById("registerError");

const fieldErrors = {
  nama: document.getElementById("namaError"),
  email: document.getElementById("emailError"),
  no_hp: document.getElementById("noHpError"),
  password: document.getElementById("passwordError"),
  konfirmasi_password: document.getElementById("konfirmasiPasswordError"),
};

function clearFieldError(input) {
  const error = fieldErrors[input.name];
  if (!error) return;

  error.textContent = "";
  error.hidden = true;
  input.closest(".field").classList.remove("field--error");
}

function clearRegisterError() {
  Object.keys(fieldErrors).forEach((name) => {
    const input = registerForm.elements.namedItem(name);
    if (input) clearFieldError(input);
  });
  registerError.textContent = "";
  registerError.hidden = true;
}

function showRegisterError(message) {
  const normalizedMessage = message.toLowerCase();
  let fieldName;

  if (normalizedMessage.includes("nama")) {
    fieldName = "nama";
  } else if (normalizedMessage.includes("email")) {
    fieldName = "email";
  } else if (normalizedMessage.includes("nomor hp")) {
    fieldName = "no_hp";
  } else if (normalizedMessage.includes("konfirmasi")) {
    fieldName = "konfirmasi_password";
  } else if (normalizedMessage.includes("kata sandi") || normalizedMessage.includes("password")) {
    fieldName = "password";
  }

  const input = fieldName && registerForm.elements.namedItem(fieldName);
  if (input) {
    const error = fieldErrors[fieldName];
    error.textContent = message;
    error.hidden = false;
    input.closest(".field").classList.add("field--error");
    input.focus();
    return;
  }

  registerError.textContent = message;
  registerError.hidden = false;
}

Object.entries(fieldErrors).forEach(([name, error]) => {
  const input = registerForm.elements.namedItem(name);
  input.addEventListener("input", () => {
    clearFieldError(input);
    registerError.hidden = true;
    registerError.textContent = "";
  });
});

noHpInput.addEventListener("input", () => {
  noHpInput.value = noHpInput.value.replace(/\D/g, "");
});

namaInput.addEventListener("input", () => {
  clearNamaButton.hidden = namaInput.value === "";
});

clearNamaButton.addEventListener("click", () => {
  namaInput.value = "";
  clearNamaButton.hidden = true;
  namaInput.focus();
});

emailInput.addEventListener("input", () => {
  clearEmailButton.hidden = emailInput.value === "";
});

clearEmailButton.addEventListener("click", () => {
  emailInput.value = "";
  clearEmailButton.hidden = true;
  emailInput.focus();
});

document.querySelectorAll(".password-toggle").forEach((button) => {
  button.addEventListener("click", () => {
    const passwordInput = document.getElementById(button.dataset.target);
    const isHidden = passwordInput.type === "password";

    passwordInput.type = isHidden ? "text" : "password";
    button.setAttribute(
      "aria-label",
      isHidden ? "Sembunyikan kata sandi" : "Tampilkan kata sandi",
    );
    button.style.color = isHidden ? "var(--color-primary-600)" : "";
  });
});

registerForm.addEventListener("submit", async function (e) {
  e.preventDefault();
  clearRegisterError();

  const formData = new FormData(registerForm);

  try {
    const response = await fetch("/?action=customer-register", {
      method: "POST",
      body: formData,
    });

    const text = await response.text();
    const result = JSON.parse(text);

    if (!result.success) {
      showRegisterError(result.message || "Registrasi gagal. Periksa kembali data Anda.");
      return;
    }

    sessionStorage.setItem(
      "registrationSuccessMessage",
      result.message || "Registrasi berhasil. Silakan login.",
    );
    window.location.href = "/?page=customer-login";
  } catch (error) {
    console.error("ERROR REGISTER:", error);

    showRegisterError("Terjadi kesalahan saat melakukan registrasi. Silakan coba lagi.");
  }
});
