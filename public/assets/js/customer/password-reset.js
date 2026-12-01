const resetMessage = document.getElementById("resetMessage");

function showResetMessage(message, success = false) {
  resetMessage.textContent = message;
  resetMessage.classList.toggle("flash-message--success", success);
  resetMessage.setAttribute("role", success ? "status" : "alert");
  resetMessage.hidden = false;
}

async function submitResetForm(form) {
  const button = form.querySelector('button[type="submit"]');
  if (button) button.disabled = true;
  try {
    const response = await fetch(form.action, {
      method: "POST",
      body: new FormData(form),
      headers: { Accept: "application/json" },
    });
    const result = await response.json();
    if (result.redirect) {
      window.location.href = result.redirect;
      return result;
    }
    showResetMessage(result.message || "Permintaan gagal diproses.", result.success === true);
    return result;
  } catch {
    showResetMessage("Terjadi kesalahan. Silakan coba lagi.");
    return null;
  } finally {
    if (button) button.disabled = false;
  }
}

document.querySelectorAll("[data-reset-form]").forEach((form) => {
  form.addEventListener("submit", (event) => {
    event.preventDefault();
    submitResetForm(form);
  });
});

const resendForm = document.getElementById("resendCodeForm");
const resendButton = document.getElementById("resendCodeButton");
if (resendForm && resendButton) {
  let timer;
  const startCountdown = (seconds) => {
    const deadline = Date.now() + seconds * 1000;
    clearTimeout(timer);

    function updateCountdown() {
      const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      resendButton.disabled = remaining > 0;
      resendButton.textContent = remaining > 0
        ? `Kirim ulang kode (${remaining} detik)`
        : "Kirim ulang kode";
      if (remaining > 0) timer = setTimeout(updateCountdown, 1000);
    }

    updateCountdown();
  };
  startCountdown(Number(resendButton.dataset.retryAfter));
  resendForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (resendButton.disabled) return;
    const result = await submitResetForm(resendForm);
    if (result?.success) startCountdown(result.retry_after);
  });
}
