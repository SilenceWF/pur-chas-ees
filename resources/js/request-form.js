// The lines of a request with their running totals. The server computes the real amounts again.
export default (config) => ({
    lines: config.lines,
    documentType: config.documentType,
    init() {
        if (!this.lines.length) this.add();
    },
    add() {
        this.lines.push({ description: '', product_code: '', quantity: '1', unit_price: '', monthly_consumption: '', vat_rate: config.vatRate });
    },
    remove(i) {
        this.lines.splice(i, 1);
        if (!this.lines.length) this.add();
    },
    // Same reading of 1.234,56 / 1,234.56 as App\Support\Money.
    number(text) {
        let s = String(text ?? '').replace(/[\s€]/g, '');
        if (!/^\d[\d.,]*$/.test(s)) return 0;
        const dot = s.lastIndexOf('.');
        const comma = s.lastIndexOf(',');
        let decimal = null;
        if (dot >= 0 && comma >= 0) decimal = dot > comma ? '.' : ',';
        else if (dot >= 0 || comma >= 0) {
            const sep = dot >= 0 ? '.' : ',';
            const grouped = new RegExp(`^\\d{1,3}(\\${sep}\\d{3})+$`).test(s);
            if (!(grouped && (sep === config.thousands || s.split(sep).length > 2))) decimal = sep;
        }
        if (decimal === null) return Number(s.replace(/[.,]/g, ''));
        const at = s.lastIndexOf(decimal);
        return Number(s.slice(0, at).replace(/[.,]/g, '') + '.' + s.slice(at + 1)) || 0;
    },
    amount(line) {
        return Math.round(this.number(line.quantity) * this.number(line.unit_price) * 100);
    },
    get net() {
        return this.lines.reduce((sum, l) => sum + this.amount(l), 0);
    },
    get vat() {
        if (this.documentType !== 'invoice') return 0;
        return this.lines.reduce((sum, l) => sum + Math.round((this.amount(l) * Number(l.vat_rate)) / 10000), 0);
    },
    money(cents) {
        return new Intl.NumberFormat(config.locale, { style: 'currency', currency: config.currency }).format(cents / 100);
    },
});
