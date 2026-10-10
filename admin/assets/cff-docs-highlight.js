(() => {
    document.querySelectorAll('.cff-docs-content pre code.language-html').forEach(code => {
        const source = code.textContent;
        const tokenPattern = /<!--[\s\S]*?-->|<\/?[a-zA-Z][\w:-]*(?:\s+[^<>]*?)?\s*\/?>/g;
        const fragment = document.createDocumentFragment();
        let cursor = 0;
        let match;

        const addText = (text) => {
            if (text) fragment.append(document.createTextNode(text));
        };

        while ((match = tokenPattern.exec(source))) {
            addText(source.slice(cursor, match.index));
            const token = match[0];
            const tokenNode = document.createElement('span');

            if (token.startsWith('<!--')) {
                tokenNode.className = 'cff-token-comment';
                tokenNode.textContent = token;
            } else {
                const tagMatch = token.match(/^<\/?([a-zA-Z][\w:-]*)/);
                const closingTag = token.startsWith('</');
                let offset = tagMatch ? tagMatch[0].length : 1;
                tokenNode.append(document.createTextNode(closingTag ? '</' : '<'));

                if (tagMatch) {
                    const tag = document.createElement('span');
                    tag.className = 'cff-token-tag';
                    tag.textContent = tagMatch[1];
                    tokenNode.append(tag);
                    offset = tagMatch[0].length;
                }

                const tail = token.slice(offset, token.length - (token.endsWith('>') ? 1 : 0));
                const attributePattern = /([\w:-]+)(\s*=\s*)("[^"]*"|'[^']*'|[^\s>]+)/g;
                let attrCursor = 0;
                let attributeMatch;
                while ((attributeMatch = attributePattern.exec(tail))) {
                    addTokenText(tokenNode, tail.slice(attrCursor, attributeMatch.index));
                    const attribute = document.createElement('span');
                    attribute.className = 'cff-token-attr';
                    attribute.textContent = attributeMatch[1];
                    tokenNode.append(attribute, document.createTextNode(attributeMatch[2]));
                    const value = document.createElement('span');
                    value.className = 'cff-token-value';
                    value.textContent = attributeMatch[3];
                    tokenNode.append(value);
                    attrCursor = attributePattern.lastIndex;
                }
                addTokenText(tokenNode, tail.slice(attrCursor));
                tokenNode.append(document.createTextNode('>'));
            }

            fragment.append(tokenNode);
            cursor = tokenPattern.lastIndex;
        }

        addText(source.slice(cursor));
        code.replaceChildren(fragment);
    });

    document.querySelectorAll('.cff-docs-content pre code.language-php').forEach(code => {
        const source = code.textContent;
        const tokens = /<\?php|\?>|&lt;\?php|\?&gt;|&lt;\/?[a-zA-Z][\w:-]*(?:\s+[^<>]*?)?\s*\/?>|<\/?[a-zA-Z][\w:-]*(?:\s+[^<>]*?)?\s*\/?>|\/\*[\s\S]*?\*\/|\/\/[^\n]*|#[^\n]*|'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|\$[a-zA-Z_][\w]*|\b(?:if|else|elseif|endif|while|endwhile|foreach|endforeach|as|echo|return|new|true|false|null)\b|\b(?:esc_html|esc_url|the_permalink|the_post_thumbnail|the_title)\b/g;
        const fragment = document.createDocumentFragment();
        let cursor = 0;
        let match;

        while ((match = tokens.exec(source))) {
            if (match.index > cursor) fragment.append(document.createTextNode(source.slice(cursor, match.index)));
            const token = match[0];
            const span = document.createElement('span');
            if (/^(<\?php|\?>|&lt;\?php|\?&gt;)$/.test(token)) {
                span.className = 'cff-token-php-tag';
            } else if (/^(\/\*|\/\/|#)/.test(token)) {
                span.className = 'cff-token-comment';
            } else if (/^['"]/.test(token)) {
                span.className = 'cff-token-string';
            } else if (token.startsWith('$')) {
                span.className = 'cff-token-variable';
            } else if (/^(if|else|elseif|endif|while|endwhile|foreach|endforeach|as|echo|return|new|true|false|null)$/.test(token)) {
                span.className = 'cff-token-keyword';
            } else if (/^(esc_html|esc_url|the_permalink|the_post_thumbnail|the_title)$/.test(token)) {
                span.className = 'cff-token-function';
            } else if (/^(<|&lt;)/.test(token)) {
                span.className = 'cff-token-tag';
            }
            span.textContent = token;
            fragment.append(span);
            cursor = tokens.lastIndex;
        }

        if (cursor < source.length) fragment.append(document.createTextNode(source.slice(cursor)));
        code.replaceChildren(fragment);
    });

    function addTokenText(parent, text) {
        if (text) parent.append(document.createTextNode(text));
    }
})();
