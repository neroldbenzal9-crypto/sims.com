// Confirmation dialogs and administrator password reset prompts.
document.addEventListener('submit', function (event) {
  var form = event.target;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    event.preventDefault();
    return;
  }
  if (form.dataset.prompt) {
    var password = window.prompt(form.dataset.prompt);
    if (!password) {
      event.preventDefault();
      return;
    }
    form.querySelector('input[name="password"]').value = password;
  }
});
