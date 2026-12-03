// Extensão de imagem do Tiptap com NodeView próprio: redimensionar, alinhar/flutuar, legenda, barrinha flutuante e arrastar manual.
import { mergeAttributes } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import { NodeSelection } from '@tiptap/pm/state';
import { ICON_PATHS, svgIcon } from '../icons.js';
import { resolveDropPos, resolveImageDropPos, resolveParagraphSideDropPos, moveNodeTo } from '../drop-helpers.js';

// Extensão de imagem com NodeView personalizado:
// – atributo "width" controlável pelos handles de redimensionar
// – atributo "align" (left/center/right/null) controlável pela barrinha
//   flutuante que aparece ao selecionar a imagem — "esquerda"/"direita"
//   usa float de verdade, pra o texto do(s) parágrafo(s) seguintes fluir
//   ao redor da imagem em vez de ficar embaixo (como legendas ao lado de
//   foto em jornal/revista); "centro" continua em bloco (própria linha)
// – atributo "caption" (legenda) — vira um <figcaption> abaixo da imagem
//   no HTML publicado
// – handles nos 4 cantos aparecem ao clicar; arraste o handle para
//   redimensionar a imagem diretamente no editor
// – draggable: true mantém o arrastar nativo do ProseMirror
export const ResizableImage = Image.extend({
    draggable: true,

    addAttributes() {
        return {
            ...this.parent(),
            width: {
                default: null,
                parseHTML: (element) => element.style.width || null,
                renderHTML: () => ({}), // combinado no renderHTML() abaixo
            },
            // Independente de "width": só é definida quando o usuário usa
            // uma alça de BORDA (meio de cima/baixo, ver addNodeView) pra
            // esticar só na vertical — sempre em px (diferente de "width",
            // % não funciona pra altura sem a imagem ter um ancestral de
            // altura definida). Uma alça de CANTO zera isto de volta (volta
            // a seguir a largura proporcionalmente, pela proporção natural
            // da imagem).
            height: {
                default: null,
                parseHTML: (element) => element.style.height || null,
                renderHTML: () => ({}), // combinado no renderHTML() abaixo
            },
            align: {
                default: null,
                parseHTML: (element) => element.style.float === 'left' ? 'left'
                    : element.style.float === 'right' ? 'right'
                    : element.style.marginLeft === 'auto' && element.style.marginRight === 'auto' ? 'center'
                    : null,
                renderHTML: () => ({}), // combinado abaixo
            },
            caption: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-caption') || null,
                renderHTML: () => ({}), // combinado abaixo
            },
        };
    },

    renderHTML({ node, HTMLAttributes }) {
        // "float" pra esquerda/direita: o texto dos parágrafos seguintes
        // flui ao redor da imagem em vez de ficar embaixo — mesma lógica
        // do addNodeView() acima, aplicada aqui pro HTML publicado (fora
        // do editor) ficar igual ao que se vê editando.
        const sideBySide = node.attrs.align === 'left' || node.attrs.align === 'right';
        const styleParts = sideBySide ? [`float: ${node.attrs.align}`] : ['display: block'];
        if (node.attrs.width) styleParts.push(`width: ${node.attrs.width}`);
        if (node.attrs.height) styleParts.push(`height: ${node.attrs.height}`);
        // "clear" só nos casos NÃO flutuantes: sem isso, centralizada/sem
        // alinhamento ainda é um bloco comum, que não limpa float sozinho
        // — poderia ficar sobreposta a uma imagem flutuante anterior em
        // vez de começar limpa embaixo dela.
        if (node.attrs.align === 'center') styleParts.push('margin-left: auto', 'margin-right: auto', 'margin-bottom: 0', 'clear: both');
        else if (node.attrs.align === 'left') styleParts.push('margin-top: 0', 'margin-right: 1rem', 'margin-bottom: 0.5rem');
        else if (node.attrs.align === 'right') styleParts.push('margin-top: 0', 'margin-left: 1rem', 'margin-bottom: 0.5rem');
        else styleParts.push('margin-bottom: 0', 'clear: both');

        if (node.attrs.caption) {
            const figureAttrs = mergeAttributes(this.options.HTMLAttributes, {
                style: `${styleParts.join('; ')}; margin-top: 0;`,
                'data-caption': node.attrs.caption,
            });
            return ['figure', figureAttrs,
                ['img', mergeAttributes(HTMLAttributes, { style: 'display: block; width: 100%;' })],
                ['figcaption', { style: 'text-align: center; font-size: 0.875em; color: #64748b; margin-top: 0.375em;' }, node.attrs.caption],
            ];
        }

        const imgAttrs = mergeAttributes(this.options.HTMLAttributes, HTMLAttributes, {
            style: styleParts.join('; '),
        });

        return ['img', imgAttrs];
    },

    addNodeView() {
        return ({ node, getPos, editor }) => {
            // outer: controla a posição/alinhamento no documento. "block"
            // (própria linha) por padrão, mas vira float (esquerda/direita)
            // quando alinhada — é isso que faz o texto do(s) parágrafo(s)
            // seguintes fluir ao redor da imagem (e também permite duas
            // imagens ficarem lado a lado). Não usamos mais "draggable"
            // nativo do HTML aqui — ver o mousedown manual no "inner", mais
            // abaixo, e o comentário ali do porquê.
            const outer = document.createElement('div');
            outer.style.cssText = 'display: block; line-height: 0; user-select: none; vertical-align: top;';

            // inner: inline-block que abraça a imagem de forma precisa.
            // Outline de seleção, handles e a barrinha flutuante são
            // ancorados aqui via position:absolute.
            const inner = document.createElement('div');
            inner.style.cssText = 'display: inline-block; position: relative; cursor: grab; line-height: 0;';

            const img = document.createElement('img');
            // margin: 0 anula o "margin-top/bottom: 2em" que o Tailwind
            // Typography (".prose img", classe do editor) aplicaria aqui —
            // sem isso a imagem fica deslocada pra baixo dentro do "inner",
            // e o contorno/handles (que abraçam o "inner") ficam bem maiores
            // que a imagem, desalinhados.
            img.style.cssText = 'display: block; max-width: 100%; margin: 0;';
            // <img> tem arrastar nativo próprio do navegador — mesmo sem
            // usarmos mais "draggable" no outer, o <img> ainda tentaria
            // iniciar o drag nativo dele por conta própria.
            img.draggable = false;

            // Legenda mostrada embaixo da imagem, só no editor (no HTML
            // publicado o renderHTML já gera o <figcaption> de verdade).
            const captionEl = document.createElement('div');
            captionEl.style.cssText = 'text-align: center; font-size: 0.8125rem; color: var(--text-muted); margin-top: 0.375rem; font-style: italic;';

            // Sincroniza atributos do nó com o DOM.
            const syncAttrs = (attrs) => {
                img.src = attrs.src || '';
                img.alt = attrs.alt || '';
                if (attrs.title) img.title = attrs.title;

                // "inner" é inline-block (abraça o conteúdo) e width:% no
                // filho cria uma referência circular — o navegador resolve
                // usando a largura disponível do bloco (editor inteiro) em
                // vez da própria imagem, fazendo o inner (e as alças, que
                // são ancoradas nele) ficarem do tamanho do editor. Por
                // isso convertemos % para px aqui só para exibição no
                // editor; o atributo (e o HTML publicado) continua em %.
                if (attrs.width && attrs.width.endsWith('%')) {
                    const pct = parseFloat(attrs.width) / 100;
                    const availableWidth = editor.view.dom.clientWidth;
                    img.style.width = availableWidth ? `${Math.round(availableWidth * pct)}px` : attrs.width;
                } else {
                    img.style.width = attrs.width || '';
                }
                // "height" é sempre px (ver addAttributes) — some (volta a
                // seguir a proporção natural da imagem) quando null.
                img.style.height = attrs.height || '';

                // Alinhamento à esquerda/direita usa float de verdade — o
                // texto do(s) parágrafo(s) seguintes flui ao redor da
                // imagem em vez de ficar embaixo (e outra imagem alinhada
                // do mesmo lado também encosta, pela própria mecânica do
                // float). "Centro"/sem alinhamento continua "block" (própria
                // linha, centralizada por margin:auto).
                if (attrs.align === 'left' || attrs.align === 'right') {
                    outer.style.display = 'block';
                    outer.style.float = attrs.align;
                    outer.style.clear = '';
                    outer.style.marginLeft = attrs.align === 'right' ? '1rem' : '';
                    outer.style.marginRight = attrs.align === 'left' ? '1rem' : '';
                    outer.style.marginBottom = '0.5rem';
                } else {
                    outer.style.display = 'block';
                    outer.style.float = 'none';
                    // Mesmo sem flutuar, ainda é um bloco comum — sem
                    // "clear" poderia ficar sobreposta a uma imagem
                    // flutuante anterior em vez de começar limpa embaixo.
                    outer.style.clear = 'both';
                    outer.style.marginLeft = attrs.align === 'center' ? 'auto' : '';
                    outer.style.marginRight = attrs.align === 'center' ? 'auto' : '';
                    outer.style.marginBottom = '';
                }

                captionEl.textContent = attrs.caption || '';
                captionEl.style.display = attrs.caption ? 'block' : 'none';
            };
            syncAttrs(node.attrs);

            inner.appendChild(img);
            inner.appendChild(captionEl);
            outer.appendChild(inner);

            // Cria um handle de redimensionamento num dos cantos do inner.
            const makeHandle = (posH, posV) => {
                const cursorMap = {
                    'left-top': 'nw-resize', 'right-top': 'ne-resize',
                    'left-bottom': 'sw-resize', 'right-bottom': 'se-resize',
                };
                const handle = document.createElement('div');
                handle.style.cssText = `
                    position: absolute;
                    ${posH}: -6px;
                    ${posV}: -6px;
                    width: 12px;
                    height: 12px;
                    background: #fff;
                    border: 2px solid var(--admin-primary, #0C4A34);
                    border-radius: 2px;
                    cursor: ${cursorMap[`${posH}-${posV}`]};
                    display: none;
                    z-index: 20;
                    box-shadow: 0 1px 3px rgba(0,0,0,.25);
                `;

                handle.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    e.stopPropagation();

                    const startX     = e.clientX;
                    const startWidth = img.getBoundingClientRect().width;
                    // Handles à esquerda (NW/SW) invertem o sinal do dx.
                    const sign = posH === 'right' ? 1 : -1;

                    // Alça de canto = redimensionar PROPORCIONAL: zera a
                    // altura manual (se houver, ver alças de borda abaixo)
                    // assim que o arraste começa, pra voltar a seguir a
                    // proporção natural da imagem a partir da nova largura.
                    img.style.height = '';

                    const onMove = (mv) => {
                        const newW = Math.max(40, startWidth + sign * (mv.clientX - startX));
                        img.style.width = `${newW}px`;
                    };

                    const onUp = () => {
                        document.removeEventListener('mousemove', onMove);
                        document.removeEventListener('mouseup', onUp);

                        // Converte px final em % relativa à largura do editor.
                        const finalPx = img.getBoundingClientRect().width;
                        const editorW = editor.view.dom.clientWidth || finalPx;
                        const pct     = Math.round((finalPx / editorW) * 100);
                        const pos = typeof getPos === 'function' ? getPos() : null;
                        if (pos !== null) {
                            editor.chain()
                                .setNodeSelection(pos)
                                .updateAttributes('image', { width: `${pct}%`, height: null })
                                .run();
                        }
                    };

                    document.addEventListener('mousemove', onMove);
                    document.addEventListener('mouseup', onUp);
                });

                inner.appendChild(handle);
                return handle;
            };

            // Alça no meio de uma borda (topo/baixo = só altura, em px;
            // esquerda/direita = só largura, em %, igual às de canto) —
            // permite esticar num eixo só, deixando a imagem desproporcional
            // de propósito (ex.: logo largo e baixo, foto bem vertical).
            const makeEdgeHandle = (side) => {
                const vertical = side === 'top' || side === 'bottom';
                const styleBySide = {
                    top: 'top: -6px; left: 50%; transform: translateX(-50%); cursor: n-resize;',
                    bottom: 'bottom: -6px; left: 50%; transform: translateX(-50%); cursor: s-resize;',
                    left: 'left: -6px; top: 50%; transform: translateY(-50%); cursor: w-resize;',
                    right: 'right: -6px; top: 50%; transform: translateY(-50%); cursor: e-resize;',
                };
                const handle = document.createElement('div');
                handle.style.cssText = `
                    position: absolute;
                    ${styleBySide[side]}
                    width: 12px;
                    height: 12px;
                    background: #fff;
                    border: 2px solid var(--admin-primary, #0C4A34);
                    border-radius: 2px;
                    display: none;
                    z-index: 20;
                    box-shadow: 0 1px 3px rgba(0,0,0,.25);
                `;

                handle.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    e.stopPropagation();

                    const startX = e.clientX;
                    const startY = e.clientY;
                    const startRect = img.getBoundingClientRect();
                    // Alças de cima/esquerda invertem o sinal do delta.
                    const sign = (side === 'bottom' || side === 'right') ? 1 : -1;

                    const onMove = (mv) => {
                        if (vertical) {
                            const newH = Math.max(20, startRect.height + sign * (mv.clientY - startY));
                            img.style.height = `${newH}px`;
                        } else {
                            const newW = Math.max(40, startRect.width + sign * (mv.clientX - startX));
                            img.style.width = `${newW}px`;
                        }
                    };

                    const onUp = () => {
                        document.removeEventListener('mousemove', onMove);
                        document.removeEventListener('mouseup', onUp);

                        const pos = typeof getPos === 'function' ? getPos() : null;
                        if (pos === null) return;

                        if (vertical) {
                            const finalPx = Math.round(img.getBoundingClientRect().height);
                            editor.chain().setNodeSelection(pos).updateAttributes('image', { height: `${finalPx}px` }).run();
                        } else {
                            const finalPx = img.getBoundingClientRect().width;
                            const editorW = editor.view.dom.clientWidth || finalPx;
                            const pct     = Math.round((finalPx / editorW) * 100);
                            editor.chain().setNodeSelection(pos).updateAttributes('image', { width: `${pct}%` }).run();
                        }
                    };

                    document.addEventListener('mousemove', onMove);
                    document.addEventListener('mouseup', onUp);
                });

                inner.appendChild(handle);
                return handle;
            };

            // 8 handles: 4 cantos (NW/NE/SW/SE, proporcional) + 4 bordas
            // (topo/baixo/esquerda/direita, só um eixo por vez).
            const handles = [
                makeHandle('left',  'top'),
                makeHandle('right', 'top'),
                makeHandle('left',  'bottom'),
                makeHandle('right', 'bottom'),
                makeEdgeHandle('top'),
                makeEdgeHandle('bottom'),
                makeEdgeHandle('left'),
                makeEdgeHandle('right'),
            ];

            // Barrinha flutuante (estilo TinyMCE): aparece embaixo da
            // imagem quando selecionada, com alinhar/legenda/ALT. Roda os
            // comandos direto no editor (não passa pelos métodos do Alpine
            // porque este NodeView não tem acesso ao x-data do componente).
            const toolbar = document.createElement('div');
            toolbar.style.cssText = `
                position: absolute; top: 100%; left: 50%; transform: translateX(-50%);
                margin-top: 8px; display: none; z-index: 20;
                background: var(--bg-surface, #fff); border: 1px solid var(--border-color, #e2e8f0);
                border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,.15);
                padding: 4px; gap: 2px; align-items: center;
            `;
            toolbar.style.display = 'none';

            const runOnThisImage = (fn) => {
                const pos = typeof getPos === 'function' ? getPos() : null;
                if (pos === null) return;
                editor.chain().setNodeSelection(pos).run();
                fn(editor);
            };

            const toolbarButton = (html, title, onClick, active = false) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.title = title;
                btn.setAttribute('aria-label', title);
                btn.innerHTML = html;
                btn.style.cssText = `
                    display: inline-flex; align-items: center; justify-content: center;
                    padding: 6px 8px; border-radius: 6px; cursor: pointer; border: none;
                    background: ${active ? 'var(--bg-hover, #f1f5f9)' : 'transparent'};
                    color: var(--text-secondary, #475569); font-size: 11px; font-weight: 700;
                `;
                btn.addEventListener('mouseenter', () => { btn.style.background = 'var(--bg-hover, #f1f5f9)'; });
                btn.addEventListener('mouseleave', () => { btn.style.background = active ? 'var(--bg-hover, #f1f5f9)' : 'transparent'; });
                // stopPropagation além do preventDefault — sem isso o
                // mousedown "escapa" pro listener de arrastar do "inner"
                // (mais abaixo) e clicar num botão da barrinha dispara o
                // início de um arraste da imagem por engano.
                btn.addEventListener('mousedown', (e) => { e.preventDefault(); e.stopPropagation(); });
                btn.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
                toolbar.appendChild(btn);
                return btn;
            };

            // Sem botão de ALT/Legenda de propósito: eram os dois últimos
            // da barrinha e, em imagens menores/mais perto da próxima,
            // faziam a barrinha cobrir o conteúdo logo abaixo. Quem
            // precisar de ALT/legenda ainda pode editar via "Ver código".
            const rebuildToolbar = (attrs) => {
                toolbar.innerHTML = '';
                toolbarButton(svgIcon(ICON_PATHS.alignLeft), 'Alinhar à esquerda', () => runOnThisImage((e) => e.chain().updateAttributes('image', { align: 'left' }).run()), attrs.align === 'left');
                toolbarButton(svgIcon(ICON_PATHS.alignCenter), 'Centralizar', () => runOnThisImage((e) => e.chain().updateAttributes('image', { align: 'center' }).run()), attrs.align === 'center');
                toolbarButton(svgIcon(ICON_PATHS.alignRight), 'Alinhar à direita', () => runOnThisImage((e) => e.chain().updateAttributes('image', { align: 'right' }).run()), attrs.align === 'right');
                toolbarButton(svgIcon(ICON_PATHS.alignNone), 'Remover alinhamento', () => runOnThisImage((e) => e.chain().updateAttributes('image', { align: null }).run()), !attrs.align);
            };
            rebuildToolbar(node.attrs);
            inner.appendChild(toolbar);

            const showHandles = () => handles.forEach(h => { h.style.display = 'block'; });
            const hideHandles = () => handles.forEach(h => { h.style.display = 'none'; });

            // Arrastar pra reposicionar a imagem — calculado na mão (mesma
            // técnica da tabela, ver TableFloatingToolbar), não com o
            // drag-and-drop nativo do navegador: confirmado via
            // instrumentação que esse mecanismo dispara dragstart/dragover/
            // drop certinho, mas nunca reordena o documento neste editor.
            // Fica no "inner" (não no "outer"): handles e botões da
            // barrinha já fazem stopPropagation no mousedown deles, então
            // um mousedown que chega aqui é sempre fora dessas áreas.
            let dropIndicator = null;
            inner.addEventListener('mousedown', (event) => {
                // Só previne o comportamento padrão quando a imagem JÁ está
                // selecionada: nesse caso o navegador assume que é um
                // "arrastar o conteúdo selecionado" nativo do contenteditable
                // — isso TOMA os mousemove/mouseup seguintes pra si (nenhum
                // dos dois chega no document, nem com addEventListener
                // capturing), fazendo o nosso arraste manual (onMove/onUp
                // abaixo) nunca rodar. Em QUALQUER outro caso (imagem ainda
                // não selecionada) NÃO se pode prevenir aqui — é o próprio
                // ProseMirror, no mousedown que ainda vai borbulhar pra
                // view.dom depois deste handler, que cria a NodeSelection no
                // clique simples; com preventDefault incondicional (como
                // estava antes) ele nunca cria, e clicar na imagem não
                // selecionava nada.
                const pos = typeof getPos === 'function' ? getPos() : null;
                const { selection } = editor.state;
                const alreadySelected = pos !== null && selection instanceof NodeSelection && selection.from === pos;
                if (alreadySelected) {
                    event.preventDefault();
                }
                const startX = event.clientX;
                const startY = event.clientY;
                let didMove = false;

                const onMove = (moveEvent) => {
                    if (!didMove && (Math.abs(moveEvent.clientX - startX) > 4 || Math.abs(moveEvent.clientY - startY) > 4)) {
                        didMove = true;
                        hideHandles();
                        toolbar.style.display = 'none';
                        inner.style.cursor = 'grabbing';
                        if (!dropIndicator) {
                            dropIndicator = document.createElement('div');
                            dropIndicator.style.cssText = `
                                position: absolute; z-index: 30;
                                background: var(--admin-primary, #0C4A34); border-radius: 2px; pointer-events: none;
                            `;
                            document.body.appendChild(dropIndicator);
                        }
                    }
                    if (!didMove) {
                        return;
                    }
                    const drop = resolveImageDropPos(editor.view, img, moveEvent.clientX, moveEvent.clientY)
                        || resolveParagraphSideDropPos(editor.view, moveEvent.clientX, moveEvent.clientY)
                        || resolveDropPos(editor.view, moveEvent.clientX, moveEvent.clientY);
                    if (!drop || !drop.rect) {
                        dropIndicator.style.display = 'none';
                        return;
                    }
                    dropIndicator.style.display = 'block';
                    if (drop.side === 'left' || drop.side === 'right') {
                        // Barra VERTICAL encostada na borda esquerda/direita da
                        // imagem alvo — sinaliza "vai ficar do lado", não embaixo.
                        dropIndicator.style.width = '3px';
                        dropIndicator.style.height = `${drop.rect.height}px`;
                        dropIndicator.style.left = `${(drop.side === 'left' ? drop.rect.left : drop.rect.right) + window.scrollX - 1}px`;
                        dropIndicator.style.top = `${drop.rect.top + window.scrollY}px`;
                    } else {
                        // Barra horizontal (empilhar em cima/embaixo), igual tabela.
                        dropIndicator.style.width = `${drop.rect.width}px`;
                        dropIndicator.style.height = '3px';
                        dropIndicator.style.left = `${drop.rect.left + window.scrollX}px`;
                        dropIndicator.style.top = `${(drop.side === 'bottom' ? drop.rect.bottom : drop.rect.top) + window.scrollY - 1}px`;
                    }
                };

                const onUp = (upEvent) => {
                    document.removeEventListener('mousemove', onMove);
                    document.removeEventListener('mouseup', onUp);
                    inner.style.cursor = 'grab';
                    if (dropIndicator) {
                        dropIndicator.style.display = 'none';
                    }
                    if (!didMove) {
                        return; // só clique: seleciona a imagem normalmente, sem mover
                    }

                    const pos = typeof getPos === 'function' ? getPos() : null;
                    if (pos === null) {
                        return;
                    }
                    const imgNode = editor.state.doc.nodeAt(pos);
                    if (!imgNode) {
                        return;
                    }
                    const drop = resolveImageDropPos(editor.view, img, upEvent.clientX, upEvent.clientY)
                        || resolveParagraphSideDropPos(editor.view, upEvent.clientX, upEvent.clientY)
                        || resolveDropPos(editor.view, upEvent.clientX, upEvent.clientY);
                    if (!drop) {
                        return;
                    }

                    if (drop.side === 'left' || drop.side === 'right') {
                        // Soltando do lado de OUTRA IMAGEM, as duas sempre
                        // flutuam "left": é a ordem no documento (ver
                        // moveNodeTo) que decide quem fica mais à esquerda
                        // ou direita, já que floats do mesmo lado se
                        // empilham na ordem em que aparecem no HTML.
                        // Soltando do lado de um PARÁGRAFO (não imagem), o
                        // lado escolhido é o alinhamento de verdade — é a
                        // própria imagem que flutua esquerda/direita em
                        // relação ao texto.
                        const isImageTarget = drop.targetNode?.type?.name === 'image';
                        const align = isImageTarget ? 'left' : drop.side;
                        if (isImageTarget && drop.targetNode.attrs.align !== 'left' && drop.targetNode.attrs.align !== 'right') {
                            editor.view.dispatch(editor.view.state.tr.setNodeMarkup(drop.targetPos, undefined, { ...drop.targetNode.attrs, align }));
                        }
                        const moved = moveNodeTo(editor.view, pos, imgNode, drop.pos, { align });
                        if (!moved && imgNode.attrs.align !== align) {
                            // Já estava adjacente (nenhuma posição pra mudar) —
                            // só falta alinhar ela também, pra caber do lado.
                            const freshPos = typeof getPos === 'function' ? getPos() : pos;
                            editor.view.dispatch(editor.view.state.tr.setNodeMarkup(freshPos, undefined, { ...imgNode.attrs, align }));
                        }
                    } else {
                        // Soltou em cima/embaixo: volta pro modo empilhado (bloco),
                        // mesmo que já estivesse alinhada à esquerda/direita antes.
                        const moved = moveNodeTo(editor.view, pos, imgNode, drop.pos, { align: null });
                        if (!moved && imgNode.attrs.align) {
                            const freshPos = typeof getPos === 'function' ? getPos() : pos;
                            editor.view.dispatch(editor.view.state.tr.setNodeMarkup(freshPos, undefined, { ...imgNode.attrs, align: null }));
                        }
                    }
                };

                document.addEventListener('mousemove', onMove);
                document.addEventListener('mouseup', onUp);
            });

            return {
                dom: outer,
                contentDOM: null,

                update(updatedNode) {
                    if (updatedNode.type.name !== 'image') return false;
                    syncAttrs(updatedNode.attrs);
                    rebuildToolbar(updatedNode.attrs);
                    return true;
                },

                selectNode() {
                    showHandles();
                    toolbar.style.display = 'flex';
                    // Outline no inner — abraça só a imagem
                    inner.style.outline       = '2px solid var(--admin-primary, #0C4A34)';
                    inner.style.outlineOffset = '2px';
                    inner.style.cursor        = 'grabbing';
                },

                deselectNode() {
                    hideHandles();
                    toolbar.style.display = 'none';
                    inner.style.outline       = '';
                    inner.style.outlineOffset = '';
                    inner.style.cursor        = 'grab';
                },

                destroy() {
                    if (dropIndicator) {
                        dropIndicator.remove();
                    }
                },
            };
        };
    },
});
