<script>
    (function () {
        const post = (url, data) => fetch(url, {
            method: 'POST', credentials: 'same-origin', body: JSON.stringify(data),
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        });
        let loading = null;
        const razorpay = () => window.Razorpay ? Promise.resolve() : (loading ??= new Promise((ok, no) => {
            const s = document.createElement('script');
            s.src = 'https://checkout.razorpay.com/v1/checkout.js';
            s.onload = () => window.Razorpay ? ok() : no();
            s.onerror = () => { loading = null; s.remove(); no(); };
            document.head.append(s);
        }));

        window.planPay = (o) => ({
            months: o.months, busy: false, step: 'Opening', error: '', note: '',
            init() { razorpay().catch(() => {}); },
            async open() {
                if (this.busy) return;
                Object.assign(this, { busy: true, step: 'Opening', error: '' });
                try {
                    const r = await post(o.start, { months: this.months, invoice: o.invoice });
                    const d = await r.json().catch(() => ({}));
                    if (r.status === 401 || r.status === 419) { location.reload(); return; }
                    if (! r.ok) throw r.status === 429 ? 'Please wait a few minutes and try again.' : (d.message || '');
                    if (d.redirect) { location.href = d.redirect; return; } // an earlier payment had gone through
                    await razorpay();
                    new window.Razorpay({
                        ...d.checkout,
                        handler: (p) => this.paid(d.order, p),
                        modal: { ondismiss: () => this.closed(d.order), confirm_close: true },
                    }).open();
                } catch (e) {
                    this.busy = false;
                    this.error = typeof e === 'string' && e ? e : 'The payment window could not be opened. No money was taken. Check your internet and try again.';
                }
            },
            async paid(order, p) {
                this.step = 'Confirming';
                let signedOut = false;
                for (let i = 0; i < 3; i++) {
                    try {
                        const r = await post(o.confirm, { order, payment: p.razorpay_payment_id, signature: p.razorpay_signature, invoice: o.invoice });
                        const d = await r.json().catch(() => ({}));
                        if (d.redirect) { location.href = d.redirect; return; }
                        if (r.status === 401 || r.status === 419) { signedOut = true; break; } // logged out in another tab: asking again cannot help
                        if (r.status === 422) { this.busy = false; this.error = d.message; return; }
                    } catch (e) { /* no internet for a moment */ }
                    await new Promise((ok) => setTimeout(ok, 2500));
                }
                // The server hears of it from Razorpay as well.
                this.note = 'Your subscription starts in a few minutes, and we will email you. Please do not pay again. '
                    + (signedOut ? 'You were signed out, so sign in again to see it.' : 'If no email comes, write to ' + o.email + '.');
            },
            // Closed the window. Some pay in their UPI app and close it before it notices.
            async closed(order) {
                this.step = 'Checking';
                try {
                    const d = await (await post(o.confirm, { order, invoice: o.invoice })).json();
                    if (d.redirect) { location.href = d.redirect; return; }
                } catch (e) { /* nothing was paid, as far as we know */ }
                this.busy = false;
            },
        });

        window.planWait = (o) => ({
            init() {
                let left = 12;
                const ask = async () => {
                    try {
                        const d = await (await post(o.url, { order: o.order })).json();
                        if (d.paid) { location.href = d.redirect; return; }
                    } catch (e) { /* asked again below */ }
                    if (--left > 0) setTimeout(ask, 10000);
                };
                setTimeout(ask, 4000);
            },
        });
    })();
</script>
