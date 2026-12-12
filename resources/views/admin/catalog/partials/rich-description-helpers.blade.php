<script>
window.DhansreeRichEditor = window.DhansreeRichEditor || (function () {
    function escapeHtmlText(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function plainTextToHtml(raw) {
        const clean = String(raw || '').replace(/\r\n?/g, '\n').trim();
        if (!clean) return '';
        return clean
            .split(/\n{2,}/)
            .map((para) => '<p>' + escapeHtmlText(para).replace(/\n/g, '<br>') + '</p>')
            .join('');
    }

    function normalizeHtml(rawHtml) {
        if (!rawHtml) return '';
        const str = String(rawHtml).trim();
        if (!str) return '';

        const hasTags = /<\/?(?:p|br|div|ul|ol|li|strong|b|em|i|span)\b[^>]*>/i.test(str);
        const source = hasTags ? str : plainTextToHtml(str);

        const parser = new DOMParser();
        const doc = parser.parseFromString(source, 'text/html');
        const allowed = new Set(['P', 'BR', 'UL', 'OL', 'LI', 'STRONG', 'EM']);

        const cleanNode = (parent) => {
            Array.from(parent.childNodes).forEach((child) => {
                if (child.nodeType !== Node.ELEMENT_NODE) {
                    return;
                }

                let tag = child.tagName.toUpperCase();

                // Map <b> -> <strong>, <i> -> <em>, <div> -> <p>
                if (tag === 'B' || tag === 'I' || tag === 'DIV') {
                    const mappedTag = tag === 'B' ? 'strong' : (tag === 'I' ? 'em' : 'p');
                    const replacement = doc.createElement(mappedTag);
                    while (child.firstChild) {
                        replacement.appendChild(child.firstChild);
                    }
                    child.replaceWith(replacement);
                    cleanNode(replacement);
                    return;
                }

                // Convert browser-generated styled spans (bold/italic) into semantic tags
                if (tag === 'SPAN') {
                    const style = (child.getAttribute('style') || '').toLowerCase();
                    const isBold = /font-weight\s*:\s*(bold|[6-9]00)/.test(style);
                    const isItalic = /font-style\s*:\s*italic/.test(style);
                    if (isBold || isItalic) {
                        const replacement = doc.createElement(isBold ? 'strong' : 'em');
                        while (child.firstChild) {
                            replacement.appendChild(child.firstChild);
                        }
                        child.replaceWith(replacement);
                        cleanNode(replacement);
                        return;
                    }
                }

                if (!allowed.has(tag)) {
                    const frag = doc.createDocumentFragment();
                    cleanNode(child);
                    while (child.firstChild) {
                        frag.appendChild(child.firstChild);
                    }
                    child.replaceWith(frag);
                    return;
                }

                Array.from(child.attributes).forEach((attr) => child.removeAttribute(attr.name));
                cleanNode(child);
            });
        };

        cleanNode(doc.body);
        return doc.body.innerHTML.trim();
    }

    function applyCommand(editorEl, command, syncCallback) {
        if (!editorEl) return;
        editorEl.focus();
        if (command === 'clearFormat') {
            document.execCommand('removeFormat', false, null);
        } else {
            document.execCommand(command, false, null);
        }
        if (typeof syncCallback === 'function') {
            syncCallback(normalizeHtml(editorEl.innerHTML));
        }
    }

    return {
        normalizeHtml,
        applyCommand,
    };
})();
</script>
