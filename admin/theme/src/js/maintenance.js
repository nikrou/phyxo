$('[data-action="appCache"]').on('click', function(e) {
  e.preventDefault();

  const button = this;
  const fetch_params = {
    method: 'POST',
    body: new FormData(button.form),
    mode: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    credentials: 'same-origin'
  };

  fetch(button.formAction, fetch_params)
    .then(response => {
      // Cache clear
    	document.location.reload();
    });
});
