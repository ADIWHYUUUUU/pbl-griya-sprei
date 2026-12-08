function createLoginBlock(emailInput, submitButton, loginMessage, showLoginMessage, clearLoginMessage, isSubmitting) {
  const blockedEmails = new Map();
  let blockTimer;

  function update() {
    const email = emailInput.value.trim().toLowerCase();
    const blockedUntil = blockedEmails.get(email) || 0;
    const secondsLeft = Math.ceil((blockedUntil - Date.now()) / 1000);
    clearTimeout(blockTimer);
    submitButton.disabled = isSubmitting() || secondsLeft > 0;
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
    blockTimer = setTimeout(update, 1000);
  }

  return {
    update,
    record(email, response, result) {
      if (response.status !== 429 || !Number.isInteger(result.retry_after) || result.retry_after <= 0) {
        return false;
      }
      blockedEmails.set(email.toLowerCase(), Date.now() + result.retry_after * 1000);
      return true;
    },
  };
}
