customElements.define('display-image', class extends HTMLElement {

    static get observedAttributes() {
        return ['src', 'w', 'h', 'q', 'mode'];
    }

    constructor() {
        super();
    }

    connectedCallback() {

        this.ready = false;

        setTimeout(() => {
            this.render();
            this.ready = true;
        }, 0);
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (this.ready && oldValue !== newValue) this.render();
    }

    render() {

        const src = this.getAttribute('src');
        const h = this.getAttribute('h') || 'original';
        const w = this.getAttribute('w') || 'original';
        const mode = this.getAttribute('mode') || 'bestFit';

        if (!src|| !w || !h) {
            return;
        }

        const canvas = document.createElement('canvas');
        const width = parseInt(w, 10);
        const height = parseInt(h, 10);

        if (!Number.isNaN(width) && width > 0) canvas.width = width;
        if (!Number.isNaN(height) && height > 0) canvas.height = height;

        canvas.style.verticalAlign = 'middle';
        canvas.style.backgroundRepeat = 'no-repeat';
        canvas.style.backgroundPosition = '50% 50%';
        canvas.style.backgroundSize = 'contain';

        this.replaceChildren(canvas);

        let img = new Image(),
            uri = App.route(`/assets/thumbnail?src=${encodeURIComponent(src)}&m=${encodeURIComponent(mode)}&mime=auto&w=${encodeURIComponent(w)}&h=${encodeURIComponent(h)}`);

        img.onload = () => {
            canvas.style.backgroundImage = `url("${uri.replace(/"/g, '%22')}")`;
        };

        img.src = uri;
    }

});
