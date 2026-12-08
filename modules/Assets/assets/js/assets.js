import "../components/display-image.js";

// Global Vue components
VueView.component('asset-preview', 'assets:assets/vue-components/asset-preview.js');
VueView.component('field-asset', 'assets:assets/vue-components/field-asset.js');

App.on('field-richtext-init', evt => {
    let editor = evt.params[0];

    editor.extensionManager.extensions.forEach(ext => {
        switch (ext.name) {
            case 'link':
                ext.options.protocols.push('assets')
                break;
        }
    });
});

App.on('field-richtext-image-sources', evt => {
    let img = evt.params[0];

    img.sources['Assets'] = () => {

        VueView.ui.modal('assets:assets/dialogs/asset-picker.js', { filter: { type: 'image' } }, {

            onSelect: (asset) => {
                img.src = App.base(`#uploads:${asset.path}`);
            }

        });
    };
});

App.on('field-richtext-link-sources', evt => {
    let link = evt.params[0];

    link.sources['Assets'] = () => {

        VueView.ui.modal('assets:assets/dialogs/asset-picker.js', {}, {

            onSelect: (asset) => {
                link.href = location.origin + App.route(`/assets/link/${asset._id}`);
            }

        });
    };
});

App.utils.$interpolate.fns.$image = function (asset, w = 25, h = 25, mode = 'bestFit', q = 80) {

    if (!asset || !asset._id || asset.type !== 'image') return '';

    return `<display-image class="kiss-display-inline-block" src="${App.utils.escape(asset._id)}" w="${App.utils.escape(w)}" h="${App.utils.escape(h)}" mode="${App.utils.escape(mode)}" q="${App.utils.escape(q)}" style="vertical-align: middle;"></display-image>`;
};

App.utils.selectAsset = function (callback, filter = null) {

    let opts = {};

    if (filter) opts.filter = filter;

    VueView.ui.modal('assets:assets/dialogs/asset-picker.js', opts, {
        onSelect: (asset) => {
            callback(asset);
        }
    });
}
