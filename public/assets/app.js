'use strict';

document.querySelector('#show-password')?.addEventListener('change', (event) => {
    event.target.form.querySelectorAll('[name="password"], [name="confirm_password"]').forEach((input) => {
        input.type = event.target.checked ? 'text' : 'password';
    });
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const action = event.submitter?.textContent.trim();
        if (!window.confirm(action ? action + '?' : 'Confirm this action?')) event.preventDefault();
    });
});

const tableObserver = new ResizeObserver((entries) => {
    entries.forEach(({target}) => {
        if (target.scrollWidth > target.clientWidth) {
            target.tabIndex = 0;
            target.setAttribute('role', 'region');
            target.setAttribute('aria-label', target.closest('.panel')?.querySelector('h2')?.textContent || 'Scrollable table');
        } else {
            target.removeAttribute('tabindex');
            target.removeAttribute('role');
            target.removeAttribute('aria-label');
        }
    });
});
document.querySelectorAll('.scroll').forEach((table) => tableObserver.observe(table));

const incident = document.querySelector('[name="violation_id"]');
if (incident) {
    const fields = ['student_id', 'violation_type', 'violation_date', 'violation_description']
        .map((name) => incident.form.elements.namedItem(name));
    const update = () => {
        const existing = incident.value !== '0';
        fields.forEach((field) => {
            field.disabled = existing;
            field.closest('label').hidden = existing;
        });
    };
    incident.addEventListener('change', update);
    update();
}

document.querySelectorAll('[data-qr]').forEach((canvas) => {
    const code = qrcode(0, 'M');
    code.addData(canvas.dataset.qr);
    code.make();
    const size = code.getModuleCount();
    const scale = 5;
    canvas.width = canvas.height = (size + 8) * scale;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#000';
    for (let row = 0; row < size; row++) {
        for (let col = 0; col < size; col++) {
            if (code.isDark(row, col)) ctx.fillRect((col + 4) * scale, (row + 4) * scale, scale, scale);
        }
    }
});

if (window.Chart) {
    document.querySelectorAll('[data-chart]').forEach((canvas) => {
        const series = JSON.parse(canvas.dataset.series);
        new Chart(canvas, {
            type: canvas.dataset.chart,
            data: {
                labels: series.map(({label}) => label),
                datasets: [{
                    data: series.map(({value}) => Number(value)),
                    backgroundColor: canvas.dataset.chart === 'pie'
                        ? ['#E76F2E', '#3E2C23', '#D9AB83', '#875438', '#F5E9D8']
                        : '#E76F2E',
                    borderColor: '#3E2C23',
                }],
            },
            options: {plugins: {legend: {display: canvas.dataset.chart === 'pie'}}},
        });
    });
}

document.querySelectorAll('.scan').forEach((button) => {
    const scanner = button.closest('.qr-scanner');
    const video = scanner.querySelector('video');
    const status = scanner.querySelector('[role="status"]');
    const reference = button.form.querySelector('[name="reference"], [name="ref"]');
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', {willReadFrequently: true});
    let stream;
    let frame;
    let attempt = 0;

    function stop(message = '') {
        attempt++;
        cancelAnimationFrame(frame);
        stream?.getTracks().forEach((track) => track.stop());
        stream = undefined;
        video.srcObject = null;
        video.hidden = true;
        button.textContent = 'Scan QR with camera';
        status.textContent = message;
    }

    button.addEventListener('click', async () => {
        if (button.textContent === 'Stop camera') {
            stop();
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            stop('Camera access requires HTTPS or localhost. Enter the QR reference instead.');
            return;
        }
        const current = ++attempt;
        button.textContent = 'Stop camera';
        status.textContent = 'Requesting camera access…';
        try {
            const camera = await navigator.mediaDevices.getUserMedia({
                video: {facingMode: {ideal: 'environment'}},
                audio: false,
            });
            if (current !== attempt) {
                camera.getTracks().forEach((track) => track.stop());
                return;
            }
            stream = camera;
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            if (current !== attempt) return;
            status.textContent = 'Hold the QR code in view.';
            function read() {
                if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
                    const scale = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
                    const width = Math.round(video.videoWidth * scale);
                    const height = Math.round(video.videoHeight * scale);
                    if (canvas.width !== width || canvas.height !== height) {
                        canvas.width = width;
                        canvas.height = height;
                    }
                    ctx.drawImage(video, 0, 0, width, height);
                    const pixels = ctx.getImageData(0, 0, width, height);
                    const result = jsQR(pixels.data, width, height);
                    if (result && /^[a-f0-9]{48}$/i.test(result.data)) {
                        reference.value = result.data.toLowerCase();
                        stop('QR reference scanned.');
                        if (reference.name === 'ref') button.form.requestSubmit();
                        else reference.focus();
                        return;
                    }
                    if (result) status.textContent = 'This QR code is not a MyFKLab reference.';
                }
                frame = requestAnimationFrame(read);
            }
            frame = requestAnimationFrame(read);
        } catch {
            if (current === attempt) stop('Camera unavailable. Check permissions or enter the QR reference.');
        }
    });
    window.addEventListener('pagehide', () => stop());
});
