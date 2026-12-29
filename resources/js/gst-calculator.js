/* The GST calculator on the home page and on /gst-calculator: a desk
 * calculator with GST keys, and the paper slip it prints. */
const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen',
    'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

function words(n) {
    if (n < 20) return ONES[n];
    if (n < 100) return `${TENS[Math.floor(n / 10)]} ${ONES[n % 10]}`.trim();
    for (const [size, name] of [[1e7, 'Crore'], [1e5, 'Lakh'], [1e3, 'Thousand'], [100, 'Hundred']]) {
        if (n >= size) return `${words(Math.floor(n / size))} ${name} ${words(n % size)}`.trim();
    }
    return '';
}

export function rupeesInWords(amount) {
    const paise = Math.round((Number(amount) || 0) * 100);
    const r = Math.floor(paise / 100);
    const p = paise % 100;
    if (!r && !p) return 'Rupees Zero Only';
    return [r ? `Rupees ${words(r)}` : '', p ? `${r ? 'and ' : ''}Paise ${words(p)}` : '', 'Only'].filter(Boolean).join(' ');
}

const money = (n) => (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/* Digits and one point only, two decimals, up to 11 figures before the point. */
function clean(text) {
    const [whole, ...rest] = String(text).replace(/[^\d.]/g, '').split('.');
    const int = whole.replace(/^0+(?=\d)/, '').slice(0, 11);
    return rest.length ? `${int || '0'}.${rest.join('').slice(0, 2)}` : int;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('gstCalculator', (home) => ({
        raw: '10000', rate: 18, mode: 'exclusive', supply: 'intra',
        editing: false,
        fresh: true, // the next key starts a new amount, as on a real calculator
        copied: false,

        init() {
            // A shared link opens with the sender's own figures.
            const q = new URLSearchParams(location.search);
            if (parseFloat(q.get('amount')) >= 0) this.raw = clean(q.get('amount'));
            if (q.has('rate')) this.setRate(q.get('rate'));
            if (['inclusive', 'exclusive'].includes(q.get('mode'))) this.mode = q.get('mode');
            if (['intra', 'inter'].includes(q.get('supply'))) this.supply = q.get('supply');
        },

        get shown() {
            if (this.editing) return this.raw;
            if (!this.raw) return '0';
            const [int, dec] = this.raw.split('.');
            return Number(int).toLocaleString('en-IN') + (dec === undefined ? '' : `.${dec}`);
        },
        type(text) { this.raw = clean(text); this.fresh = false; },
        press(key) {
            if (key === 'C') this.raw = '';
            else if (key === 'back') this.raw = this.raw.slice(0, -1);
            else this.raw = clean((this.fresh ? '' : this.raw) + key);
            this.fresh = false;
        },
        setRate(value) { this.rate = Math.min(100, Math.max(0, parseFloat(value) || 0)); },

        get out() {
            const amount = parseFloat(this.raw) || 0;
            const round = (n) => +n.toFixed(2);
            let base, gst, total;
            if (this.mode === 'inclusive') {
                total = round(amount);
                base = round(amount / (1 + this.rate / 100));
                gst = round(total - base);
            } else {
                base = round(amount);
                gst = round(base * this.rate / 100);
                total = round(base + gst);
            }
            if (this.supply === 'inter') return { base, gst, total, cgst: 0, sgst: 0 };
            // Within a state each half is rounded on its own, as on an invoice
            // (InvoiceCalculator), so CGST and SGST are always equal.
            const cgst = round(base * this.rate / 200);
            gst = round(cgst * 2);
            if (this.mode === 'inclusive') base = round(total - gst);
            else total = round(base + gst);
            return { base, gst, total, cgst, sgst: cgst };
        },
        get half() { return +(this.rate / 2).toFixed(3); },
        get inWords() { return rupeesInWords(this.out.total); },
        money,

        link(source) {
            return `${home}?${new URLSearchParams({
                amount: this.raw || 0, rate: this.rate, mode: this.mode, supply: this.supply,
                utm_source: source, utm_medium: 'share', utm_campaign: 'gst_calculator',
            })}`;
        },
        get text() {
            const o = this.out;
            return [
                '*GST calculation*',
                `Taxable value: ₹${money(o.base)}`,
                ...(this.supply === 'intra'
                    ? [`CGST ${this.half}%: ₹${money(o.cgst)}`, `SGST ${this.half}%: ₹${money(o.sgst)}`]
                    : [`IGST ${this.rate}%: ₹${money(o.gst)}`]),
                `*Total: ₹${money(o.total)}*`,
            ].join('\n');
        },
        get whatsapp() { return `https://wa.me/?text=${encodeURIComponent(`${this.text}\n\n${this.link('whatsapp')}`)}`; },
        async copy() {
            this.copied = await window.copyText(`${this.text.replaceAll('*', '')}\n\n${this.link('copy')}`);
            setTimeout(() => { this.copied = false; }, 2000);
        },
    }));
});
