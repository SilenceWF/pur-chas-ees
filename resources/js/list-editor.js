// Rows that can be added, removed and reordered, for Admin → Forms and Admin → Lists.
let uid = 0;
const tag = (item) => ({ _id: ++uid, ...item });
const texts = (value) => ({ el: value?.el ?? '', en: value?.en ?? '' });
// Values come back from a refused save as "0" and "1".
const flag = (value, fallback = false) => (value === undefined || value === null ? fallback : !(value === false || value === 0 || value === '0' || value === ''));

const rows = {
    move(list, i, by) {
        const j = i + by;
        if (j >= 0 && j < list.length) list.splice(j, 0, list.splice(i, 1)[0]);
    },
};

export const formEditor = (state) => {
    const field = (f) => tag({
        ...f,
        label: texts(f.label),
        hint: texts(f.hint),
        builtin: flag(f.builtin),
        enabled: flag(f.enabled, true),
        required: flag(f.required),
        wide: flag(f.wide),
        own_only: flag(f.own_only),
        source: f.source ?? 'options',
        options: Object.values(f.options ?? {}).map((o) => tag({ key: o.key ?? '', name: texts(o.name) })),
        open: false,
    });
    return {
        ...rows,
        title: texts(state.title),
        pdf_title: texts(state.pdf_title),
        summary: texts(state.summary),
        columns: { product_code: flag(state.columns.product_code), monthly_consumption: flag(state.columns.monthly_consumption) },
        fields: state.fields.map(field),
        steps: state.steps.map((s) => tag({ ...s, name: texts(s.name), categories: s.categories ?? [], min_amount: s.min_amount ?? '' })),
        addField() {
            const added = field({ key: '', type: 'text' });
            added.open = true;
            this.fields.push(added);
        },
        addOption(f) {
            f.options.push(tag({ key: '', name: texts() }));
        },
        addStep() {
            this.steps.push(tag({ key: '', name: texts(), approver: 'department_lead', categories: [], min_amount: '' }));
        },
    };
};

export const listEditor = (state) => {
    const item = (i) => tag({
        ...i,
        key: i.key ?? '',
        name: texts(i.name),
        active: flag(i.active, true),
        quote_required: flag(i.quote_required),
        code: i.code ?? '',
        limit: i.limit ?? '',
    });
    return {
        ...rows,
        categories: state.categories.map(item),
        payment_methods: state.payment_methods.map(item),
        return_methods: state.return_methods.map(item),
        add(list) {
            this[list].push(item({}));
        },
    };
};
