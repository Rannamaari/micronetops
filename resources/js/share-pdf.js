// "Share PDF" button for invoices, quotations and purchase orders.
// Makes a PDF of the page in the browser, then opens the phone's share sheet
// (WhatsApp, Viber, email...) with the PDF attached. Where the browser cannot
// share files (some desktop browsers) the PDF is downloaded instead and the
// customer's WhatsApp chat is opened, so the file can be dropped in.
import html2pdf from 'html2pdf.js';

function whatsappNumber(phone) {
    const digits = String(phone || '').replace(/\D+/g, '');
    if (digits.length === 7) return '960' + digits;
    if (digits.length >= 10) return digits;
    return null;
}

function download(file) {
    const url = URL.createObjectURL(file);
    const a = document.createElement('a');
    a.href = url;
    a.download = file.name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

function setup(button) {
    const target = document.querySelector(button.dataset.target);
    if (!target) return;

    const filename = button.dataset.filename || 'document.pdf';
    const label = button.querySelector('[data-share-label]') || button;
    const status = document.querySelector(button.dataset.status || '[data-share-status]');
    const defaultLabel = label.textContent;

    const say = (text) => { if (status) status.textContent = text || ''; };

    let file = null;
    let building = null;

    const build = () => {
        if (file) return Promise.resolve(file);
        if (!building) {
            building = html2pdf()
                .set({
                    margin: [8, 8, 10, 8],
                    filename,
                    image: { type: 'jpeg', quality: 0.95 },
                    html2canvas: {
                        scale: 2,
                        useCORS: true,
                        backgroundColor: '#ffffff',
                        ignoreElements: (el) => el.classList && el.classList.contains('no-print'),
                    },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['css', 'legacy'], avoid: ['tr'] },
                })
                .from(target)
                .outputPdf('blob')
                .then((blob) => {
                    file = new File([blob], filename, { type: 'application/pdf' });
                    return file;
                })
                .catch((error) => {
                    building = null;
                    throw error;
                });
        }
        return building;
    };

    const canShareFiles = (f) => {
        try {
            return !!(navigator.canShare && navigator.share && navigator.canShare({ files: [f] }));
        } catch (e) {
            return false;
        }
    };

    button.addEventListener('click', async () => {
        let pdf = file;
        if (!pdf) {
            button.disabled = true;
            label.textContent = 'Making PDF…';
            try {
                pdf = await build();
            } catch (e) {
                say('Could not make the PDF. Please use Print instead.');
                return;
            } finally {
                button.disabled = false;
                label.textContent = defaultLabel;
            }
        }

        if (canShareFiles(pdf)) {
            try {
                await navigator.share({ files: [pdf], title: button.dataset.title || filename });
                say('');
            } catch (e) {
                if (e && e.name === 'AbortError') return; // closed the share sheet
                if (e && e.name === 'NotAllowedError') {
                    say('PDF is ready. Tap Share PDF again.');
                    return;
                }
                download(pdf);
                say('PDF downloaded. Attach it in WhatsApp.');
            }
            return;
        }

        // Desktop browsers without file sharing: download and open the WhatsApp chat.
        download(pdf);
        const number = whatsappNumber(button.dataset.phone);
        if (number) {
            window.open('https://wa.me/' + number, '_blank', 'noopener');
            say('PDF downloaded. Drag it into the WhatsApp chat that just opened.');
        } else {
            say('PDF downloaded. Drag it into WhatsApp to send.');
        }
    });

    // Prepare the PDF in the background so the share sheet opens straight away on tap.
    const warmUp = () => setTimeout(() => build().catch(() => {}), 400);
    if (document.readyState === 'complete') warmUp();
    else window.addEventListener('load', warmUp, { once: true });
}

document.querySelectorAll('[data-share-pdf]').forEach(setup);
