(function () {
  "use strict";

  const CONFIRM_LOGOUT = true;
  const CART_SELECTION_KEY = "griya-sprei-cart-selection";
  const LOGOUT_TOAST_KEY = "griya-sprei-logout-notice";

  function initialize() {
    window.addEventListener("pageshow", function (event) {
      if (event.persisted) window.location.reload();
    });

    const accountDetails = document.querySelector(".user-dropdown");
    const accountTrigger = accountDetails
      ? accountDetails.querySelector(".user-dropdown__trigger")
      : null;
    const accountMenu = accountDetails
      ? accountDetails.querySelector(".user-dropdown__menu")
      : null;
    const logoutForm = document.querySelector("[data-logout-form]");
    const dialog = document.querySelector("[data-logout-dialog]");
    const cancelButton = dialog
      ? dialog.querySelector("[data-logout-cancel]")
      : null;
    const confirmButton = dialog
      ? dialog.querySelector("[data-logout-confirm]")
      : null;
    const confirmLabel = dialog
      ? dialog.querySelector("[data-logout-confirm-label]")
      : null;
    const errorMessage = dialog
      ? dialog.querySelector("[data-logout-error]")
      : null;
    let dialogReturnFocus = null;
    let logoutPending = false;

    function setAccountMenuOpen(open) {
      if (!accountDetails || !accountTrigger) return;
      accountDetails.classList.toggle("is-open", open);
      accountMenu.hidden = !open;
      accountTrigger.setAttribute("aria-expanded", String(open));
    }

    function closeToast(toast) {
      if (!toast || toast.classList.contains("is-closing")) return;
      toast.classList.add("is-closing");
      window.setTimeout(function () {
        toast.remove();
      }, 180);
    }

    function showLogoutToast() {
      if (document.querySelector(".logout-notice")) return;

      const toast = document.createElement("aside");
      toast.className = "logout-notice";
      toast.setAttribute("role", "status");
      toast.setAttribute("aria-live", "polite");

      const message = document.createElement("span");
      message.className = "logout-notice__message";
      message.textContent = "Anda telah keluar.";

      const closeButton = document.createElement("button");
      closeButton.type = "button";
      closeButton.className = "logout-notice__close";
      closeButton.setAttribute("aria-label", "Tutup notifikasi");
      closeButton.textContent = "×";
      closeButton.addEventListener("click", function () {
        closeToast(toast);
      });

      toast.append(message, closeButton);
      document.body.appendChild(toast);
      window.setTimeout(function () {
        closeToast(toast);
      }, 4000);
    }

    function initializeToast(toast) {
      const closeButton = toast.querySelector(".logout-notice__close");
      if (closeButton) {
        closeButton.addEventListener("click", function () {
          closeToast(toast);
        });
      }
      window.setTimeout(function () {
        closeToast(toast);
      }, 4000);
    }

    document.querySelectorAll(".logout-notice").forEach(initializeToast);
    if (window.sessionStorage.getItem(LOGOUT_TOAST_KEY) === "true") {
      window.sessionStorage.removeItem(LOGOUT_TOAST_KEY);
      showLogoutToast();
    }

    if (accountDetails && accountTrigger && accountMenu) {
      accountTrigger.addEventListener("click", function () {
        setAccountMenuOpen(accountMenu.hidden);
      });

      accountMenu.querySelectorAll('a[role="menuitem"]').forEach(function (item) {
        item.addEventListener("click", function () {
          setAccountMenuOpen(false);
        });
      });

      accountDetails.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !accountMenu.hidden) {
          event.preventDefault();
          setAccountMenuOpen(false);
          accountTrigger.focus();
          return;
        }

        if (event.key !== "ArrowDown" && event.key !== "ArrowUp") return;
        const items = Array.from(
          accountMenu.querySelectorAll('[role="menuitem"]:not(:disabled)')
        );
        if (items.length === 0) return;

        event.preventDefault();
        if (accountMenu.hidden) setAccountMenuOpen(true);
        const currentIndex = items.indexOf(document.activeElement);
        const nextIndex =
          event.key === "ArrowDown"
            ? (currentIndex + 1 + items.length) % items.length
            : (currentIndex <= 0 ? items.length : currentIndex) - 1;
        items[nextIndex].focus();
      });

      document.addEventListener("click", function (event) {
        if (!accountMenu.hidden && !accountDetails.contains(event.target)) {
          setAccountMenuOpen(false);
          if (accountDetails.contains(document.activeElement)) accountTrigger.focus();
        }
      });
    }

    document.querySelectorAll("[data-open-logout-dialog]").forEach(function (trigger) {
      trigger.addEventListener("click", function () {
        if (accountDetails && accountDetails.contains(trigger)) {
          setAccountMenuOpen(false);
          dialogReturnFocus = accountTrigger;
        } else {
          dialogReturnFocus = trigger;
        }

        if (CONFIRM_LOGOUT && dialog && typeof dialog.showModal === "function") {
          if (errorMessage) errorMessage.hidden = true;
          dialog.showModal();
          document.body.classList.add("logout-dialog-open");
          if (cancelButton) cancelButton.focus();
          return;
        }

        if (logoutForm) logoutForm.requestSubmit();
      });
    });

    if (dialog && logoutForm) {
      dialog.querySelectorAll("[data-logout-cancel]").forEach(function (button) {
        button.addEventListener("click", function () {
          dialog.close();
        });
      });

      dialog.addEventListener("click", function (event) {
        if (event.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        const clickedBackdrop =
          event.clientX < bounds.left ||
          event.clientX > bounds.right ||
          event.clientY < bounds.top ||
          event.clientY > bounds.bottom;
        if (clickedBackdrop) dialog.close();
      });

      dialog.addEventListener("keydown", function (event) {
        if (event.key !== "Tab") return;
        const focusable = Array.from(
          dialog.querySelectorAll('button:not(:disabled), [href], input:not(:disabled)')
        );
        if (focusable.length === 0) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      });

      dialog.addEventListener("close", function () {
        document.body.classList.remove("logout-dialog-open");
        if (!logoutPending && dialogReturnFocus) dialogReturnFocus.focus();
      });

      logoutForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (logoutPending || !confirmButton) return;
        logoutPending = true;
        if (cancelButton) cancelButton.disabled = true;
        confirmButton.disabled = true;
        confirmButton.setAttribute("aria-busy", "true");
        if (confirmLabel) confirmLabel.textContent = "Keluar...";
        if (errorMessage) errorMessage.hidden = true;

        let response;
        try {
          response = await window.fetch(logoutForm.action, {
            method: "POST",
            body: new FormData(logoutForm),
            credentials: "same-origin",
            redirect: "follow",
          });
        } catch (error) {
          window.console.error("[logout] Request failed.", error);
          logoutPending = false;
          if (cancelButton) cancelButton.disabled = false;
          confirmButton.disabled = false;
          confirmButton.removeAttribute("aria-busy");
          if (confirmLabel) confirmLabel.textContent = "Keluar";
          if (errorMessage) errorMessage.hidden = false;
          return;
        }

        const redirectUrl = new URL(response.url, window.location.href);
        if (!response.redirected || redirectUrl.origin !== window.location.origin) {
          logoutPending = false;
          if (cancelButton) cancelButton.disabled = false;
          confirmButton.disabled = false;
          confirmButton.removeAttribute("aria-busy");
          if (confirmLabel) confirmLabel.textContent = "Keluar";
          if (errorMessage) errorMessage.hidden = false;
          return;
        }

        try {
          window.sessionStorage.removeItem(CART_SELECTION_KEY);
          window.sessionStorage.setItem(LOGOUT_TOAST_KEY, "true");
        } catch (error) {
          window.console.error("[logout] Browser session state could not be updated.", error);
        }
        window.location.assign(redirectUrl.href);
      });
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initialize);
  } else {
    initialize();
  }
})();
