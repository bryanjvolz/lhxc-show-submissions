document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('showSubmissionStep1');
  if (!form) return;

  const step1 = document.getElementById('step1');
  const step2 = document.getElementById('step2');
  const input = document.getElementById('images');
  const preview = document.getElementById('imagePreview');
  const reviewImages = document.getElementById('submissionImages');
  const dropZone = document.getElementById('dropZone');
  const address = document.getElementById('venue_address_input');
  const addressGroup = document.getElementById('venue_address_group');
  const venue = document.getElementById('venue_name');
  const booking = document.getElementById('booking_name');
  let files = [];

  form.querySelectorAll('.random-bg').forEach(element => {
    element.style.setProperty('--rotate-amt', `${Math.random() * 1.7 - 0.85}deg`);
  });

  function syncFiles() {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));
    input.files = transfer.files;
    preview.replaceChildren();
    files.forEach((file, index) => {
      const item = document.createElement('div');
      item.className = 'preview-item';
      const image = document.createElement('img');
      const url = URL.createObjectURL(file);
      image.src = url;
      image.alt = 'Flyer preview';
      image.onload = () => URL.revokeObjectURL(url);
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'remove-image';
      remove.textContent = '×';
      remove.setAttribute('aria-label', 'Remove image');
      remove.addEventListener('click', () => {
        files.splice(index, 1);
        syncFiles();
      });
      item.append(image, remove);
      preview.append(item);
    });
  }

  function addFiles(selected) {
    for (const file of selected) {
      if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        alert('Images must be JPEG or PNG and no larger than 5 MB.');
        continue;
      }
      files.push(file);
    }
    syncFiles();
  }

  input.addEventListener('change', () => addFiles(input.files));
  dropZone.addEventListener('click', event => {
    if (event.target !== input) input.click();
  });
  dropZone.addEventListener('dragover', event => event.preventDefault());
  dropZone.addEventListener('drop', event => {
    event.preventDefault();
    addFiles(event.dataTransfer.files);
  });

  function updateOrganizer() {
    const newInput = document.getElementById('new_organizer_name');
    const emailGroup = document.getElementById('booking_email_group');
    const isNew = booking.tagName === 'SELECT' && booking.value === 'new';
    if (newInput) {
      newInput.hidden = !isNew;
      newInput.required = isNew;
      if (!isNew) newInput.value = '';
    }
    emailGroup.style.display = isNew || booking.tagName !== 'SELECT' ? 'block' : 'none';
    if (!isNew && booking.tagName === 'SELECT') {
      document.getElementById('booking_email').value = booking.selectedOptions[0]?.dataset.email || '';
    }
  }

  function updateVenue() {
    const newInput = document.getElementById('new_venue_name');
    const isNew = venue.tagName !== 'SELECT' || venue.value === 'new';
    if (newInput) {
      newInput.hidden = !isNew;
      newInput.required = isNew;
      if (!isNew) newInput.value = '';
    }
    addressGroup.classList.toggle('show', isNew);
    address.required = isNew;
    if (!isNew && venue.tagName === 'SELECT') {
      document.getElementById('venue_address').value = venue.selectedOptions[0]?.dataset.address || '';
      document.getElementById('selected_venue_address').textContent = document.getElementById('venue_address').value;
    }
  }
  booking.addEventListener('change', updateOrganizer);
  venue.addEventListener('change', updateVenue);
  address.addEventListener('input', () => {
    document.getElementById('venue_address').value = address.value;
    ['venue_street', 'venue_city', 'venue_state', 'venue_zip'].forEach(id => { document.getElementById(id).value = ''; });
  });
  updateOrganizer();
  updateVenue();

  if (window.google?.maps?.places?.Autocomplete) {
    const autocomplete = new google.maps.places.Autocomplete(address, { fields: ['formatted_address', 'address_components'] });
    autocomplete.addListener('place_changed', () => {
      const place = autocomplete.getPlace();
      if (place.formatted_address) {
        address.value = place.formatted_address;
        document.getElementById('venue_address').value = place.formatted_address;
      }
    });
  }

  form.addEventListener('submit', event => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const review = document.getElementById('submissionReview');
    review.replaceChildren();
    const content = document.createElement('div');
    content.className = 'review-content';
    const fields = document.createElement('div');
    fields.className = 'review-fields';
    const labels = [
      ['Organizer', document.getElementById('new_organizer_name')?.value || (booking.selectedOptions?.[0]?.textContent || booking.value)],
      ['Venue', document.getElementById('new_venue_name')?.value || (venue.selectedOptions?.[0]?.textContent || venue.value)],
      ['Date', form.elements.show_date.value],
      ['Door time', form.elements.door_time.value],
      ['Time zone', form.elements.time_zone.value],
      ['Price', form.elements.ticket_price.value],
      ['Performers', form.elements.performers.value],
      ['Flyers', files.map(file => file.name).join(', ') || 'None'],
    ];
    labels.forEach(([label, value]) => {
      const row = document.createElement('p');
      row.textContent = `${label}: ${value}`;
      fields.append(row);
    });
    reviewImages.replaceChildren();
    files.forEach(file => {
      const image = document.createElement('img');
      const url = URL.createObjectURL(file);
      image.alt = `Flyer preview: ${file.name}`;
      image.onload = image.onerror = () => URL.revokeObjectURL(url);
      image.src = url;
      reviewImages.append(image);
    });
    content.append(fields);
    review.append(content);
    step1.hidden = true;
    step2.classList.add('show');
  });
  step2.querySelector('.back-button').addEventListener('click', () => {
    step2.classList.remove('show');
    step1.hidden = false;
  });
  step2.querySelector('.submit-button').addEventListener('click', async event => {
    const button = event.currentTarget;
    button.disabled = true;
    const data = new FormData(form);
    data.append('action', 'submit_show');
    data.append('_ajax_nonce', showSubmissions.nonce);
    try {
      const response = await fetch(showSubmissions.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' });
      let result;
      try {
        result = await response.json();
      } catch (error) {
        console.error('Submission returned a non-JSON response.', { status: response.status, contentType: response.headers.get('content-type'), error });
        throw new Error(`The server returned an unexpected response (HTTP ${response.status}). The submission may have been saved; contact the site administrator before retrying.`);
      }
      if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : result.data?.message || 'Submission failed.');
      alert(result.data.message);
      form.reset();
      files = [];
      syncFiles();
      reviewImages.replaceChildren();
      updateOrganizer();
      updateVenue();
      step2.classList.remove('show');
      step1.hidden = false;
    } catch (error) {
      alert(error.message || 'Submission failed.');
    } finally {
      button.disabled = false;
    }
  });
});
