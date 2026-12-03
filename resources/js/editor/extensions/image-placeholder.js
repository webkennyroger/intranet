// Nó temporário "Solte o arquivo aqui" inserido pelo botão "Inserir imagem" do editor Tiptap; vira uma imagem de verdade após o upload ou a URL.
// "Node" vem com o alias "TiptapNode": "Node" é também a interface global do DOM
// (Node.ELEMENT_NODE/TEXT_NODE) e importar sem alias a sombrearia.
import { Node as TiptapNode } from '@tiptap/core';
import { ICON_PATHS, svgIcon } from '../icons.js';

// Nó temporário inserido pelo botão "Inserir imagem" da toolbar — uma caixa
// tracejada "Solte o arquivo aqui" com uma barrinha flutuante (enviar arquivo /
// usar URL). Nunca fica salvo de verdade: assim que o upload termina (ou a
// URL é aplicada), vira um nó "image" de verdade no mesmo lugar — ver
// resolvePlaceholderToImage() em window.tiptapEditor(). Os três eventos
// customizados (image-placeholder-pick/-file/-url) sobem até a div raiz do
// componente porque este NodeView é DOM puro, sem acesso ao x-data do Alpine
// (mesmo motivo da barrinha flutuante da imagem em resizable-image.js).
export const ImagePlaceholder = TiptapNode.create({
    name: 'imagePlaceholder',
    group: 'block',
    atom: true,
    selectable: true,
    draggable: false,

    parseHTML() {
        return [{ tag: 'div[data-image-placeholder]' }];
    },
    renderHTML() {
        return ['div', { 'data-image-placeholder': 'true' }];
    },

    addNodeView() {
        return ({ editor, getPos }) => {
            const dispatch = (type, detail) => {
                editor.view.dom.dispatchEvent(new CustomEvent(type, { bubbles: true, detail }));
            };
            const thisPos = () => (typeof getPos === 'function' ? getPos() : null);

            const outer = document.createElement('div');
            outer.style.cssText = 'display: block; position: relative; margin: 0.5rem 0;';

            const box = document.createElement('div');
            box.style.cssText = `
                display: flex; flex-direction: column; align-items: center; justify-content: center;
                gap: 0.5rem; height: 8rem; border-radius: 8px; cursor: default;
                border: 2px dashed var(--border-color, #cbd5e1); color: var(--text-muted, #94a3b8);
            `;
            box.innerHTML = `
                ${svgIcon(ICON_PATHS.imagePlaceholder, 22)}
                <span style="font-size: 0.8125rem; font-family: ui-monospace, monospace;">Solte o arquivo aqui</span>
            `;

            const setDragOver = (on) => {
                box.style.borderColor = on ? 'var(--admin-primary, #0C4A34)' : 'var(--border-color, #cbd5e1)';
                box.style.backgroundColor = on ? 'var(--bg-hover, #f1f5f9)' : '';
            };
            box.addEventListener('dragover', (e) => { e.preventDefault(); setDragOver(true); });
            box.addEventListener('dragleave', () => setDragOver(false));
            box.addEventListener('drop', (e) => {
                e.preventDefault();
                setDragOver(false);
                const file = e.dataTransfer?.files?.[0];
                const pos = thisPos();
                if (file && pos !== null) {
                    dispatch('image-placeholder-file', { pos, file });
                }
            });

            // Barrinha flutuante com 2 modos: padrão (upload / link) e
            // "Enviar de uma URL" (voltar / campo / aplicar) — ver TinyMCE/
            // Tiptap "Insert image" como referência de design.
            const toolbar = document.createElement('div');
            toolbar.style.cssText = `
                position: absolute; top: -44px; left: 50%; transform: translateX(-50%);
                display: flex; align-items: center; gap: 2px; z-index: 20;
                background: var(--bg-surface, #fff); border: 1px solid var(--border-color, #e2e8f0);
                border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,.15); padding: 4px;
            `;

            const iconButton = (html, title, onClick) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.title = title;
                btn.setAttribute('aria-label', title);
                btn.innerHTML = html;
                btn.style.cssText = `
                    display: inline-flex; align-items: center; justify-content: center;
                    width: 28px; height: 28px; border-radius: 6px; cursor: pointer; border: none;
                    background: transparent; color: var(--text-secondary, #475569);
                `;
                btn.addEventListener('mouseenter', () => { btn.style.background = 'var(--bg-hover, #f1f5f9)'; });
                btn.addEventListener('mouseleave', () => { btn.style.background = 'transparent'; });
                btn.addEventListener('mousedown', (e) => e.preventDefault());
                btn.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
                return btn;
            };

            const renderDefaultMode = () => {
                toolbar.innerHTML = '';
                toolbar.appendChild(iconButton(svgIcon(ICON_PATHS.uploadFile), 'Enviar arquivo', () => {
                    const pos = thisPos();
                    if (pos !== null) dispatch('image-placeholder-pick', { pos });
                }));
                toolbar.appendChild(iconButton(svgIcon(ICON_PATHS.linkUrl), 'Enviar de uma URL', renderUrlMode));
            };

            const renderUrlMode = () => {
                toolbar.innerHTML = '';
                toolbar.appendChild(iconButton(svgIcon(ICON_PATHS.back), 'Voltar', renderDefaultMode));

                const label = document.createElement('span');
                label.textContent = 'Enviar de uma URL:';
                label.style.cssText = 'font-size: 0.8125rem; color: var(--text-secondary, #475569); padding: 0 4px; white-space: nowrap;';
                toolbar.appendChild(label);

                const input = document.createElement('input');
                input.type = 'text';
                input.placeholder = 'https://';
                input.style.cssText = `
                    width: 220px; font-size: 0.8125rem; padding: 4px 8px; border-radius: 6px;
                    border: 1px solid var(--admin-primary, #0C4A34); background: transparent;
                    color: var(--text-primary, #0f172a); outline: none;
                `;
                input.addEventListener('mousedown', (e) => e.stopPropagation());
                input.addEventListener('keydown', (e) => {
                    e.stopPropagation();
                    if (e.key === 'Enter') { e.preventDefault(); apply(); }
                });
                toolbar.appendChild(input);

                const apply = () => {
                    const url = input.value.trim();
                    const pos = thisPos();
                    if (url && pos !== null) dispatch('image-placeholder-url', { pos, url });
                };
                toolbar.appendChild(iconButton(svgIcon(ICON_PATHS.apply), 'Aplicar', apply));

                input.focus();
            };

            renderDefaultMode();
            outer.appendChild(toolbar);
            outer.appendChild(box);

            return {
                dom: outer,
                contentDOM: null,
                stopEvent: () => true,
                ignoreMutation: () => true,
            };
        };
    },
});
