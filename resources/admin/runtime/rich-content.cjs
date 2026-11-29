const richText = {
    ALLOWED_TAGS: ['a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'center', 'code', 'dd', 'del', 'div', 'dl', 'dt',
        'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'ins', 'kbd', 'li', 'ol', 'p', 'pre', 's',
        'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'],
    ALLOWED_ATTR: ['align', 'alt', 'border', 'cellpadding', 'cellspacing', 'class', 'colspan', 'height', 'href',
        'rowspan', 'src', 'target', 'title', 'valign', 'width'],
};

const icon = {
    ALLOWED_TAGS: ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'title', 'desc', 'img'],
    ALLOWED_ATTR: ['alt', 'class', 'cx', 'cy', 'd', 'fill', 'fill-opacity', 'fill-rule', 'height', 'opacity', 'points',
        'preserveAspectRatio', 'r', 'rx', 'ry', 'src', 'stroke', 'stroke-linecap', 'stroke-linejoin', 'stroke-opacity',
        'stroke-width', 'transform', 'viewBox', 'width', 'x', 'x1', 'x2', 'xmlns', 'y', 'y1', 'y2'],
};

const payment = {
    ALLOWED_TAGS: ['form', 'input', 'button'],
    ALLOWED_ATTR: ['action', 'method', 'type', 'name', 'value'],
};

module.exports = function adminRichContent(purifier, document) {
    function sanitize(value, policy) {
        return purifier.sanitize(typeof value === 'string' ? value : '', {
            ...policy,
            ALLOW_ARIA_ATTR: false,
            ALLOW_DATA_ATTR: false,
            RETURN_DOM: true,
        });
    }

    function requestedUrl(value) {
        if (typeof value !== 'string' || !value.trim()) return null;
        try {
            return new URL(value, document.baseURI);
        } catch {
            return null;
        }
    }

    function webUrl(url) {
        return url && ['https:', 'http:'].includes(url.protocol) && !url.username && !url.password;
    }

    function safePaymentUrl(value) {
        const url = requestedUrl(value);
        return webUrl(url) ? url.href : '';
    }

    function filterImages(body) {
        for (const image of body.querySelectorAll('img[src]')) {
            const src = image.getAttribute('src');
            const inlineRaster = /^data:image\/(?:png|jpe?g|gif|webp|bmp|x-icon|vnd\.microsoft\.icon);base64,[a-z0-9+/]+=*$/i;
            if (!webUrl(requestedUrl(src)) && !inlineRaster.test(src)) image.removeAttribute('src');
        }
    }

    function safeHtml(value) {
        const body = sanitize(value, richText);
        for (const link of body.querySelectorAll('a[href]')) {
            const url = requestedUrl(link.getAttribute('href'));
            if (url && (webUrl(url) || ['mailto:', 'tel:'].includes(url.protocol))) {
                if (link.getAttribute('target') === '_blank') {
                    link.setAttribute('rel', 'noopener noreferrer');
                    continue;
                }
            } else {
                link.removeAttribute('href');
            }
            link.removeAttribute('target');
        }
        filterImages(body);
        return body.innerHTML;
    }

    function safeEditorHtml(value) {
        if (typeof value === 'string' && !value.includes('<') && /&(?:lt|#0*60|#x0*3c);/i.test(value)) {
            value = sanitize(value, {ALLOWED_TAGS: [], ALLOWED_ATTR: []}).textContent;
        }
        return safeHtml(value);
    }

    function safeIconHtml(value) {
        const body = sanitize(value, icon);
        const paint = /^(?:#[a-f0-9]{3,8}|[a-z]+|rgba?\([\d.,%\s]+\))$/i;
        for (const element of body.querySelectorAll('[fill], [stroke]')) {
            for (const attribute of ['fill', 'stroke']) {
                if (element.hasAttribute(attribute) && !paint.test(element.getAttribute(attribute))) {
                    element.removeAttribute(attribute);
                }
            }
        }
        filterImages(body);
        return body.innerHTML;
    }

    function paymentForm(value) {
        const form = sanitize(value, payment).querySelector('form');
        if (!form) return null;
        const action = safePaymentUrl(form.getAttribute('action'));
        const method = (form.getAttribute('method') || 'get').toLowerCase();
        if (!action || !['get', 'post'].includes(method)) return null;
        const fields = [];
        for (const input of form.querySelectorAll('input[type]')) {
            const name = input.getAttribute('name');
            if (input.type === 'hidden' && name) fields.push({name, value: input.getAttribute('value') || ''});
        }
        const button = form.querySelector('button[type="submit"], input[type="submit"], button:not([type])');
        const label = button?.getAttribute('value') || button?.textContent.trim() || '';
        return {action, method, fields, label};
    }

    return {
        $safeHtml: safeHtml,
        $safeEditorHtml: safeEditorHtml,
        $safeIconHtml: safeIconHtml,
        $safePaymentUrl: safePaymentUrl,
        $paymentForm: paymentForm,
    };
};
