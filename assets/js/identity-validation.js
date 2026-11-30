(() => {
  const form = document.querySelector('[data-identity-validation]');
  if (!form) return;

  const feedback = form.querySelector('[data-validation-feedback]');
  const checkboxes = Array.from(form.querySelectorAll('input[name="assignedTo[]"]'));
  const checkboxGroup = form.querySelector('.user-check-grid');

  function validate(showFeedback) {
    const missing = [];
    const invalid = [];

    form.querySelectorAll('input[required], select[required], textarea[required]').forEach((field) => {
      const label = field.closest('.field-wrap')?.querySelector('.label')?.textContent.trim() || field.name;
      const isMissing = field.validity.valueMissing || field.value.trim() === '';
      const isInvalid = !field.validity.valid && !isMissing;

      if (isMissing) missing.push(label);
      if (isInvalid) invalid.push(label);

      if (isMissing || isInvalid) {
        field.setAttribute('aria-invalid', 'true');
      } else {
        field.removeAttribute('aria-invalid');
      }
    });

    const hasLecturer = checkboxes.some((checkbox) => checkbox.checked);
    if (checkboxGroup) {
      if (!hasLecturer) {
        missing.push('Tim dosen pengampu (pilih minimal satu checkbox)');
        checkboxGroup.setAttribute('aria-invalid', 'true');
      } else {
        checkboxGroup.removeAttribute('aria-invalid');
      }
    }

    if (showFeedback) {
      const messages = [];
      if (missing.length) messages.push(`Wajib diisi: ${missing.join(', ')}.`);
      if (invalid.length) {
        messages.push(`Periksa nilai pada: ${invalid.join(', ')}. Semester harus 1–8 dan bobot SKS harus bilangan bulat nol atau lebih.`);
      }
      feedback.textContent = messages.join(' ');
      feedback.hidden = messages.length === 0;
    }

    return missing.length === 0 && invalid.length === 0;
  }

  form.addEventListener('submit', (event) => {
    if (!validate(true)) {
      event.preventDefault();
      feedback.focus();
      feedback.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  });

  form.addEventListener('input', () => {
    if (!feedback.hidden) validate(true);
  });
  form.addEventListener('change', () => {
    if (!feedback.hidden) validate(true);
  });
})();
