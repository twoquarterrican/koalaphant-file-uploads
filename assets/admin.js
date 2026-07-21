import { uploadMultipart } from './multipart-upload.js';

const app = document.querySelector('#gallery-uploads-app');
if (app) {
  const form = app.querySelector('#gallery-upload-form');
  const nameInput = app.querySelector('#gallery-name');
  const fileInput = app.querySelector('#gallery-zip');
  const uploadKoala = app.querySelector('.gallery-upload-koala');
  const slugOutput = app.querySelector('#gallery-slug');
  const progressSection = app.querySelector('#gallery-progress');
  const progress = progressSection.querySelector('progress');
  const progressCopy = progressSection.querySelector('p');
  const errorBox = app.querySelector('#gallery-error');
  const success = app.querySelector('#gallery-success');
  const cancel = app.querySelector('#gallery-cancel');
  let controller;
  let reservation;

  const slugify = (value) => value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
    .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

  nameInput.addEventListener('input', () => { slugOutput.textContent = slugify(nameInput.value) || '—'; });

  async function wordpress(path = '', options = {}) {
    const response = await fetch(`${app.dataset.restUrl}${path}`, {
      ...options,
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': app.dataset.nonce, ...(options.headers || {}) },
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.message || `WordPress returned ${response.status}.`);
    return body;
  }

  function putPart({ url, body, signal }) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('PUT', url);
      xhr.setRequestHeader('Content-Type', 'application/octet-stream');
      xhr.onload = () => {
        if (xhr.status >= 200 && xhr.status < 300) {
          const eTag = xhr.getResponseHeader('ETag');
          eTag ? resolve(eTag) : reject(new Error('S3 did not expose an ETag. Check bucket CORS.'));
        } else reject(new Error(`S3 part upload returned ${xhr.status}.`));
      };
      xhr.onerror = () => reject(new Error('Could not reach S3. Check bucket CORS.'));
      xhr.onabort = () => reject(new DOMException('Upload cancelled.', 'AbortError'));
      signal?.addEventListener('abort', () => xhr.abort(), { once: true });
      xhr.send(body);
    });
  }

  cancel.addEventListener('click', () => controller?.abort());
  app.querySelector('[data-copy-password]').addEventListener('click', async () => {
    await navigator.clipboard.writeText(app.querySelector('[data-password]').value);
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const file = fileInput.files[0];
    errorBox.hidden = true;
    success.hidden = true;
    uploadKoala.hidden = false;
    progressSection.hidden = false;
    cancel.hidden = false;
    controller = new AbortController();
    reservation = null;

    try {
      reservation = await wordpress('', { method: 'POST', body: JSON.stringify({ name: nameInput.value, filename: file.name, size: file.size }) });
      const parts = await uploadMultipart({
        file,
        partSize: reservation.partSize,
        concurrency: 4,
        signal: controller.signal,
        signParts: async (partNumbers) => (await wordpress(`/${reservation.token}/parts`, { method: 'POST', body: JSON.stringify({ partNumbers }) })).parts,
        uploadPart: putPart,
        onProgress: ({ transferred, total }) => {
          const percent = Math.round((transferred / total) * 100);
          progress.value = percent;
          progressCopy.textContent = `${percent}% uploaded (${Math.round(transferred / 1048576)} of ${Math.round(total / 1048576)} MiB)`;
        },
      });
      const result = await wordpress(`/${reservation.token}/complete`, { method: 'POST', body: JSON.stringify({ parts }) });
      success.querySelector('[data-page-link]').href = result.pageUrl;
      success.querySelector('[data-page-link]').textContent = result.pageUrl;
      success.querySelector('[data-password]').value = result.password;
      success.hidden = false;
      progressCopy.textContent = 'Upload complete.';
    } catch (error) {
      if (reservation) await wordpress(`/${reservation.token}`, { method: 'DELETE' }).catch(() => {});
      errorBox.querySelector('p').textContent = error.name === 'AbortError' ? 'Upload cancelled.' : error.message;
      errorBox.hidden = false;
    } finally {
      cancel.hidden = true;
    }
  });
}
