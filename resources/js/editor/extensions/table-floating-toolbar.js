// Barrinha flutuante de tabela do editor Tiptap (plugin ProseMirror) com ações de linha/coluna/tabela e alça de mover a tabela.
import { Extension } from '@tiptap/core';
import { Plugin, PluginKey, NodeSelection } from '@tiptap/pm/state';
import { ICON_PATHS, svgIcon } from '../icons.js';
import { resolveDropPos, moveNodeTo } from '../drop-helpers.js';

// Barrinha flutuante que aparece ao clicar numa célula de tabela (igual
// Tiptap/TinyMCE): tabela, excluir tabela, inserir/excluir linha, inserir/
// excluir coluna. Diferente da barrinha da imagem (que é um NodeView), uma
// tabela não tem um único "nó raiz" que a gente controle com addNodeView()
// — por isso aqui é um Plugin de verdade, que acompanha toda mudança de
// seleção (view.update) pra decidir se o cursor está dentro de uma tabela
// e, se estiver, posiciona a barrinha (um <div> fixo, fora do fluxo do
// documento) encostada no topo da tabela.

const tableFloatingToolbarKey = new PluginKey('tableFloatingToolbar');

export const TableFloatingToolbar = Extension.create({
    name: 'tableFloatingToolbar',
    addProseMirrorPlugins() {
        const editor = this.editor;

        return [
            new Plugin({
                key: tableFloatingToolbarKey,
                view(view) {
                    const toolbar = document.createElement('div');
                    toolbar.style.cssText = `
                        position: absolute; display: none; z-index: 30;
                        align-items: center; gap: 2px;
                        background: var(--bg-surface, #fff); border: 1px solid var(--border-color, #e2e8f0);
                        border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,.15); padding: 4px;
                    `;
                    document.body.appendChild(toolbar);

                    const button = (path, title, onClick) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.title = title;
                        btn.setAttribute('aria-label', title);
                        btn.innerHTML = svgIcon(path, 16);
                        btn.style.cssText = `
                            display: inline-flex; align-items: center; justify-content: center;
                            width: 28px; height: 28px; border-radius: 6px; cursor: pointer; border: none;
                            background: transparent; color: var(--text-secondary, #475569);
                        `;
                        btn.addEventListener('mouseenter', () => { btn.style.background = 'var(--bg-hover, #f1f5f9)'; });
                        btn.addEventListener('mouseleave', () => { btn.style.background = 'transparent'; });
                        btn.addEventListener('mousedown', (e) => e.preventDefault());
                        btn.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
                        toolbar.appendChild(btn);
                        return btn;
                    };

                    const separator = () => {
                        const sep = document.createElement('div');
                        sep.style.cssText = 'width: 1px; height: 20px; background: var(--border-color, #e2e8f0); margin: 0 2px;';
                        toolbar.appendChild(sep);
                    };

                    button(ICON_PATHS.table, 'Propriedades da tabela', () => {
                        editor.view.dom.dispatchEvent(new CustomEvent('open-table-properties', { bubbles: true }));
                    });
                    button(ICON_PATHS.trash, 'Excluir tabela', () => editor.chain().focus().deleteTable().run());
                    separator();
                    button(ICON_PATHS.rowInsertBefore, 'Inserir linha antes', () => editor.chain().focus().addRowBefore().run());
                    button(ICON_PATHS.rowInsertAfter, 'Inserir linha depois', () => editor.chain().focus().addRowAfter().run());
                    button(ICON_PATHS.rowDelete, 'Excluir linha', () => editor.chain().focus().deleteRow().run());
                    separator();
                    button(ICON_PATHS.colInsertBefore, 'Inserir coluna antes', () => editor.chain().focus().addColumnBefore().run());
                    button(ICON_PATHS.colInsertAfter, 'Inserir coluna depois', () => editor.chain().focus().addColumnAfter().run());
                    button(ICON_PATHS.colDelete, 'Excluir coluna', () => editor.chain().focus().deleteColumn().run());

                    // Alça de "pegar e mover" (canto superior esquerdo, fora da
                    // tabela) — clicar seleciona a tabela inteira (NodeSelection,
                    // mostra o contorno azul via ".ProseMirror-selectednode") e
                    // arrastar move a tabela pra outro lugar do documento. Não
                    // usa o drag-and-drop nativo do navegador (dragstart/drop):
                    // esse mecanismo não reordena o documento neste editor (ver
                    // o mesmo problema com imagem, investigado antes) — em vez
                    // disso é um arraste calculado na mão, igual o redimensionar
                    // de linha/coluna, que já funciona de verdade.
                    const grabHandle = document.createElement('div');
                    grabHandle.title = 'Mover tabela';
                    grabHandle.innerHTML = svgIcon(ICON_PATHS.move, 14);
                    grabHandle.style.cssText = `
                        position: absolute; display: none; z-index: 30;
                        width: 22px; height: 22px; align-items: center; justify-content: center;
                        border-radius: 6px; cursor: grab;
                        background: var(--bg-surface, #fff); border: 1px solid var(--border-color, #e2e8f0);
                        color: var(--text-secondary, #475569); box-shadow: 0 2px 6px rgba(0,0,0,.15);
                    `;
                    document.body.appendChild(grabHandle);

                    const dropIndicator = document.createElement('div');
                    dropIndicator.style.cssText = `
                        position: absolute; display: none; z-index: 30; height: 3px;
                        background: var(--admin-primary, #0C4A34); border-radius: 2px; pointer-events: none;
                    `;
                    document.body.appendChild(dropIndicator);

                    // Resolve a posição de tabela/NodeSelection atual — serve
                    // tanto pro cursor comum dentro de uma célula quanto pra
                    // quando a tabela inteira já está selecionada (NodeSelection),
                    // caso em que "$from" aponta pra ANTES da tabela, não pra
                    // dentro dela.
                    const findTableStart = (state) => {
                        const { selection } = state;
                        if (selection instanceof NodeSelection && selection.node.type.spec.tableRole === 'table') {
                            return selection.from;
                        }
                        const { $from } = selection;
                        for (let d = $from.depth; d > 0; d--) {
                            if ($from.node(d).type.spec.tableRole === 'table') {
                                return $from.before(d);
                            }
                        }
                        return null;
                    };

                    grabHandle.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                        const tableStart = findTableStart(view.state);
                        if (tableStart === null) {
                            return;
                        }
                        const tableNode = view.state.doc.nodeAt(tableStart);
                        if (!tableNode) {
                            return;
                        }

                        view.dispatch(view.state.tr.setSelection(NodeSelection.create(view.state.doc, tableStart)));
                        grabHandle.style.cursor = 'grabbing';

                        // Só move de verdade se o mouse realmente se deslocou —
                        // um clique simples (mousedown+mouseup no mesmo lugar)
                        // deve só selecionar a tabela (contorno acima), não
                        // arrastar ela pra perto de si mesma.
                        const startX = event.clientX;
                        const startY = event.clientY;
                        let didMove = false;

                        const onMove = (moveEvent) => {
                            if (!didMove && (Math.abs(moveEvent.clientX - startX) > 4 || Math.abs(moveEvent.clientY - startY) > 4)) {
                                didMove = true;
                            }
                            if (!didMove) {
                                return;
                            }
                            const drop = resolveDropPos(view, moveEvent.clientX, moveEvent.clientY);
                            if (!drop || !drop.rect) {
                                dropIndicator.style.display = 'none';
                                return;
                            }
                            dropIndicator.style.display = 'block';
                            dropIndicator.style.left = `${drop.rect.left + window.scrollX}px`;
                            dropIndicator.style.width = `${drop.rect.width}px`;
                            dropIndicator.style.top = `${(drop.side === 'bottom' ? drop.rect.bottom : drop.rect.top) + window.scrollY - 1}px`;
                        };

                        const onUp = (upEvent) => {
                            document.removeEventListener('mousemove', onMove);
                            document.removeEventListener('mouseup', onUp);
                            dropIndicator.style.display = 'none';
                            grabHandle.style.cursor = 'grab';

                            if (!didMove) {
                                return; // só clique: a tabela fica selecionada, sem mover
                            }

                            const drop = resolveDropPos(view, upEvent.clientX, upEvent.clientY);
                            if (!drop) {
                                return;
                            }
                            moveNodeTo(view, tableStart, tableNode, drop.pos);
                        };

                        document.addEventListener('mousemove', onMove);
                        document.addEventListener('mouseup', onUp);
                    });

                    const updatePosition = (currentView) => {
                        // "hasFocus()" evita a barrinha aparecer sozinha ao abrir
                        // uma matéria cuja primeira coisa no corpo é uma tabela:
                        // a seleção padrão do ProseMirror ao carregar o conteúdo
                        // (sem clique nenhum do usuário ainda) fica no início do
                        // documento, que resolve "dentro" dessa tabela mesmo sem
                        // o editor estar focado/clicado.
                        const tableStart = currentView.hasFocus() ? findTableStart(currentView.state) : null;
                        if (tableStart === null) {
                            toolbar.style.display = 'none';
                            grabHandle.style.display = 'none';
                            return;
                        }
                        const dom = currentView.nodeDOM(tableStart);
                        if (!(dom instanceof HTMLElement)) {
                            toolbar.style.display = 'none';
                            grabHandle.style.display = 'none';
                            return;
                        }
                        const rect = dom.getBoundingClientRect();
                        toolbar.style.display = 'flex';
                        toolbar.style.top = `${rect.top + window.scrollY - toolbar.offsetHeight - 8}px`;
                        toolbar.style.left = `${rect.left + window.scrollX}px`;

                        grabHandle.style.display = 'flex';
                        grabHandle.style.top = `${rect.top + window.scrollY - 11}px`;
                        grabHandle.style.left = `${rect.left + window.scrollX - 11}px`;
                    };

                    updatePosition(view);

                    // A barrinha/alça são posicionadas em "px" fixos (coordenadas
                    // do documento), calculados só quando o ProseMirror dispara
                    // uma transação (ex. digitar). Rolar a área do editor (que
                    // tem scroll próprio) sozinho NÃO dispara transação nenhuma —
                    // sem isto a barrinha ficava "congelada" na posição antiga,
                    // flutuando sobre qualquer conteúdo que ficasse embaixo dela
                    // depois da rolagem. "capture: true" no window pega o evento
                    // de scroll de QUALQUER ancestral com overflow, não só da
                    // janela (eventos de scroll não "sobem"/bubble, mas passam
                    // pela fase de captura de qualquer um que esteja escutando).
                    const onScroll = () => updatePosition(view);
                    window.addEventListener('scroll', onScroll, true);

                    // "blur" não dispara transação nenhuma (só muda o foco) —
                    // sem isto, clicar fora do editor (ex. noutro campo do
                    // formulário) deixava a barrinha presa visível na tela.
                    const onBlur = () => updatePosition(view);
                    editor.on('blur', onBlur);

                    return {
                        update(updatedView) {
                            updatePosition(updatedView);
                        },
                        destroy() {
                            window.removeEventListener('scroll', onScroll, true);
                            editor.off('blur', onBlur);
                            toolbar.remove();
                            grabHandle.remove();
                            dropIndicator.remove();
                        },
                    };
                },
            }),
        ];
    },
});
