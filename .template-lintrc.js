module.exports = {
    extends: 'recommended',
    ignore: ['server/**', 'server_vendor/**', 'vendor/**', 'node_modules/**'],
    rules: {
        'no-yield-only': 'off',
        'table-groups': 'off',
        'link-href-attributes': 'off',
        'no-invalid-role': 'off',
        'no-positive-tabindex': 'off',
        'require-presentational-children': 'off',
    },
    overrides: [
        {
            // Profile editor and preview inputs are labelled by their wrapper components; left for their owners.
            files: ['addon/components/pricing/{field,fields,holiday-lists,input,item-list,money-input,quote-preview}.hbs'],
            rules: { 'require-input-label': 'off' },
        },
    ],
};
