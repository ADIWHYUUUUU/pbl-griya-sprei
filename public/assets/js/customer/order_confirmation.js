(function () {
  var dialog = document.getElementById("orderConfirmationDialog");
  var message = document.getElementById("orderConfirmationMessage");
  var acceptButton = dialog && dialog.querySelector("[data-order-confirm-accept]");
  var cancelButton = dialog && dialog.querySelector("[data-order-confirm-cancel]");
  var pendingForm = null;
  var pendingSubmitter = null;

  if (!dialog || !message || !acceptButton || !cancelButton || !dialog.showModal) return;

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute("data-order-confirm")) return;

    if (form.dataset.orderConfirmed === "true") {
      delete form.dataset.orderConfirmed;
      return;
    }

    event.preventDefault();
    pendingForm = form;
    pendingSubmitter = event.submitter && event.submitter.form === form ? event.submitter : null;
    message.textContent = form.dataset.orderConfirm;
    dialog.showModal();
  });

  acceptButton.addEventListener("click", function () {
    if (!pendingForm) return;

    var form = pendingForm;
    var submitter = pendingSubmitter;
    form.dataset.orderConfirmed = "true";
    pendingForm = null;
    pendingSubmitter = null;
    dialog.close();

    if (submitter) {
      form.requestSubmit(submitter);
    } else {
      form.requestSubmit();
    }
  });

  cancelButton.addEventListener("click", function () {
    dialog.close();
    pendingForm = null;
    pendingSubmitter = null;
  });

  dialog.addEventListener("close", function () {
    pendingForm = null;
    pendingSubmitter = null;
  });
})();
