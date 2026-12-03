// Realce de sintaxe e reindentação do HTML do modal "Ver código" do editor Tiptap (tokeniza na mão, sem Prism/CodeMirror, e sempre escapa o código do usuário).

// Realce de sintaxe HTML pro modal "Ver código" (ver tiptapEditor() em
// tiptap-editor.js) — tokeniza na mão em vez de instalar um pacote (Prism/CodeMirror)
// só pra isso; cobre tag/atributo/valor/comentário, que é o que aparece
// num HTML de artigo. Devolve HTML (com <span class="tok-...">), já
// escapado — nunca interpola o código do usuário sem escapar.
function escapeHtml(s) {
    return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function highlightTag(tag) {
    const match = tag.match(/^<(\/?)([a-zA-Z][a-zA-Z0-9-]*)([^>]*?)(\/?)>$/);
    if (!match) return escapeHtml(tag);
    const [, slash, name, rest, selfClose] = match;

    const attrRegex = /([a-zA-Z_:][a-zA-Z0-9_:.-]*)(\s*=\s*)("(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*')/g;
    let attrsHtml = '';
    let lastIndex = 0;
    let m;
    while ((m = attrRegex.exec(rest))) {
        attrsHtml += escapeHtml(rest.slice(lastIndex, m.index));
        attrsHtml += `<span class="tok-attr">${escapeHtml(m[1])}</span>${escapeHtml(m[2])}<span class="tok-string">${escapeHtml(m[3])}</span>`;
        lastIndex = m.index + m[0].length;
    }
    attrsHtml += escapeHtml(rest.slice(lastIndex));

    return `<span class="tok-bracket">&lt;${slash}</span><span class="tok-tag">${escapeHtml(name)}</span>${attrsHtml}<span class="tok-bracket">${selfClose}&gt;</span>`;
}

export function highlightHtml(code) {
    let out = '';
    let i = 0;
    const len = code.length;

    while (i < len) {
        if (code.startsWith('<!--', i)) {
            let end = code.indexOf('-->', i);
            end = end === -1 ? len : end + 3;
            out += `<span class="tok-comment">${escapeHtml(code.slice(i, end))}</span>`;
            i = end;
            continue;
        }

        if (code[i] === '<') {
            const end = code.indexOf('>', i);
            if (end === -1) {
                out += escapeHtml(code.slice(i));
                break;
            }
            out += highlightTag(code.slice(i, end + 1));
            i = end + 1;
            continue;
        }

        const next = code.indexOf('<', i);
        const stop = next === -1 ? len : next;
        out += escapeHtml(code.slice(i, stop));
        i = stop;
    }

    return out;
}

// Reindenta o HTML gerado (botão "Formatar código") refazendo a árvore via
// DOMParser e serializando com indentação — sem pacote externo. Não
// preserva espaçamento sensível de inline (ex. dentro de <pre>), mas é
// suficiente pra conferir/ajustar a estrutura do artigo.
export function formatHtmlCode(html) {
    // DOMParser devolve um documento inerte: nenhuma <img onerror>/<script> do
    // HTML do artigo executa ao ser lida (com innerHTML num <div> solto, o
    // navegador chega a carregar imagens e disparar onerror).
    const container = new DOMParser().parseFromString(html, 'text/html').body;
    const voidTags = ['img', 'br', 'hr', 'input', 'meta', 'link', 'source', 'col', 'area'];

    const walk = (node, depth) => {
        const pad = '  '.repeat(depth);

        if (node.nodeType === Node.TEXT_NODE) {
            const text = node.textContent.trim();
            return text ? `${pad}${text}\n` : '';
        }

        if (node.nodeType !== Node.ELEMENT_NODE) {
            return '';
        }

        const tag = node.tagName.toLowerCase();
        const attrs = [...node.attributes].map((a) => ` ${a.name}="${a.value}"`).join('');

        if (voidTags.includes(tag)) {
            return `${pad}<${tag}${attrs}>\n`;
        }

        const children = [...node.childNodes].map((child) => walk(child, depth + 1)).join('');

        if (!children) {
            return `${pad}<${tag}${attrs}></${tag}>\n`;
        }

        return `${pad}<${tag}${attrs}>\n${children}${pad}</${tag}>\n`;
    };

    return [...container.childNodes].map((child) => walk(child, 0)).join('').trim();
}
