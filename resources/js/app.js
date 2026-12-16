import './bootstrap';
import '../css/modal-backdrop.css';
import './join-fabric';
import './maketory';
import './data-tables';
import './report-excel-download';
import './fabric-receiving-form';
import './scrim-receiving-form';
import './sch-prod-form';
import './revision-history';
import './calibration';
import './form-enter-navigation';

import './alpine';

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-image-upload')) {
        return;
    }

    if (form.dataset.submissionPending !== 'true') {
        return;
    }

    const submitButton = form.querySelector('button[type="submit"]');
    if (!submitButton) {
        return;
    }

    submitButton.disabled = true;
    submitButton.textContent = 'Mengunggah dan memproses gambar...';
});