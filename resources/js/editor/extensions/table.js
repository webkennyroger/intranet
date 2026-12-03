// Extensões Tiptap de tabela: atributos de largura/alinhamento, altura de linha e redimensionamento vertical de linha por arraste.
import { Extension } from '@tiptap/core';
import { Table } from '@tiptap/extension-table';
import TableRow from '@tiptap/extension-table-row';
import { Plugin, PluginKey } from '@tiptap/pm/state';

// Tabela com atributos "width"/"align" — usados pelo item "Propriedades da tabela"
// do menu de tabela (openTablePropertiesModal() em window.tiptapEditor()).
// "draggable: true" deixa arrastar a tabela inteira pra outro lugar do
// documento (igual TinyMCE) — StarterKit não ativa isso por padrão.
export const TableWithStyle = Table.extend({
    draggable: true,

    addAttributes() {
        return {
            ...this.parent?.(),
            width: {
                default: null,
                parseHTML: (element) => element.style.width || null,
                renderHTML: () => ({}), // combinado no renderHTML() abaixo
            },
            align: {
                default: null,
                parseHTML: (element) => (element.style.marginLeft === 'auto' && element.style.marginRight === 'auto'
                    ? 'center'
                    : element.style.marginRight === 'auto' ? 'left'
                    : element.style.marginLeft === 'auto' ? 'right'
                    : null),
                renderHTML: () => ({}), // combinado abaixo
            },
        };
    },
    // Reaproveita o renderHTML original (que monta o <colgroup> usado pelo
    // "resizable: true" das colunas) e só adiciona width/align por cima —
    // substituir a função inteira perderia o colgroup e quebraria o
    // redimensionamento de coluna já existente.
    renderHTML({ node, HTMLAttributes }) {
        const base = this.parent({ node, HTMLAttributes });
        const tableArray = this.options.renderWrapper ? base[2] : base;

        const styleParts = [];
        if (node.attrs.width) {
            styleParts.push(`width: ${node.attrs.width}`);
        }
        if (node.attrs.align === 'center') {
            styleParts.push('margin-left: auto', 'margin-right: auto');
        } else if (node.attrs.align === 'left') {
            styleParts.push('margin-right: auto');
        } else if (node.attrs.align === 'right') {
            styleParts.push('margin-left: auto');
        }

        if (styleParts.length) {
            const existingStyle = tableArray[1].style || '';
            tableArray[1] = {
                ...tableArray[1],
                style: `${existingStyle}${existingStyle ? '; ' : ''}${styleParts.join('; ')}`,
            };
        }

        return base;
    },
});

// Linha de tabela com atributo "height" — @tiptap/extension-table-row não
// tem isso por padrão (só a largura da coluna é redimensionável de
// fábrica, via columnResizing do prosemirror-tables). Usado pelo
// TableRowResizing abaixo, que é o equivalente vertical escrito à mão.
export const TableRowWithHeight = TableRow.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            height: {
                default: null,
                parseHTML: (element) => {
                    const height = element.style.height;
                    return height ? parseInt(height, 10) : null;
                },
                renderHTML: (attributes) => (attributes.height ? { style: `height: ${attributes.height}px` } : {}),
            },
        };
    },
});

// Redimensionar a ALTURA da linha arrastando a borda de baixo — o
// "resizable: true" do TableWithStyle só cobre LARGURA de coluna
// (columnResizing do prosemirror-tables, horizontal); altura de linha não
// tem equivalente pronto, por isso é um Plugin próprio: mousemove no
// editor mostra uma alça horizontal quando o cursor está perto da borda
// de baixo de uma linha, e o arraste grava "height" nessa linha (tr), sem
// afetar a largura de nenhuma coluna — move num eixo só por vez, igual
// TinyMCE.
export const TableRowResizing = Extension.create({
    name: 'tableRowResizing',
    addProseMirrorPlugins() {
        return [
            new Plugin({
                key: new PluginKey('tableRowResizing'),
                view(view) {
                    const handle = document.createElement('div');
                    handle.className = 'table-row-resize-handle';
                    handle.style.cssText = 'position: absolute; height: 6px; cursor: row-resize; z-index: 25; display: none;';
                    document.body.appendChild(handle);

                    let activeRow = null;
                    let dragging = false;

                    const rowAtPoint = (clientX, clientY) => {
                        const el = document.elementFromPoint(clientX, clientY);
                        const cell = el?.closest('td, th');
                        if (!cell || !view.dom.contains(cell)) {
                            return null;
                        }
                        return cell.closest('tr');
                    };

                    const positionHandle = (row) => {
                        const rect = row.getBoundingClientRect();
                        handle.style.display = 'block';
                        handle.style.top = `${rect.bottom + window.scrollY - 3}px`;
                        handle.style.left = `${rect.left + window.scrollX}px`;
                        handle.style.width = `${rect.width}px`;
                    };

                    const onMouseMove = (event) => {
                        if (dragging) {
                            return;
                        }
                        const row = rowAtPoint(event.clientX, event.clientY);
                        if (!row) {
                            handle.style.display = 'none';
                            activeRow = null;
                            return;
                        }
                        const rect = row.getBoundingClientRect();
                        if (Math.abs(event.clientY - rect.bottom) > 6) {
                            handle.style.display = 'none';
                            activeRow = null;
                            return;
                        }
                        activeRow = row;
                        positionHandle(row);
                    };

                    view.dom.addEventListener('mousemove', onMouseMove);

                    handle.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                        if (!activeRow) {
                            return;
                        }

                        // Resolve a POSIÇÃO da linha no documento uma única vez,
                        // antes do arraste começar — não guardamos a referência
                        // DOM (como fazemos pra coluna/imagem) porque o próprio
                        // "resizable: true" (columnResizing do prosemirror-tables)
                        // também escuta mousemove sobre a tabela e, ao atualizar
                        // a decoração da alça de coluna, troca os <tr>/<td> por
                        // elementos novos — a referência antiga ficaria "órfã"
                        // (desconectada do documento) no meio do próprio arraste.
                        // Posição no documento não tem esse problema: ela some só
                        // se a estrutura do documento mudar, o que não acontece
                        // aqui até o dispatch final.
                        const startRect = activeRow.getBoundingClientRect();
                        const coords = view.posAtCoords({
                            left: startRect.left + 5,
                            top: startRect.top + startRect.height / 2,
                        });
                        if (!coords) {
                            return;
                        }
                        const $start = view.state.doc.resolve(coords.pos);
                        let rowDepth = null;
                        for (let d = $start.depth; d > 0; d--) {
                            if ($start.node(d).type.spec.tableRole === 'row') {
                                rowDepth = d;
                                break;
                            }
                        }
                        if (rowDepth === null) {
                            return;
                        }
                        const rowPos = $start.before(rowDepth);

                        dragging = true;
                        const startY = event.clientY;
                        const startHeight = startRect.height;

                        const onMove = (moveEvent) => {
                            const newHeight = Math.max(24, Math.round(startHeight + (moveEvent.clientY - startY)));
                            const currentDom = view.nodeDOM(rowPos);
                            if (currentDom instanceof HTMLElement) {
                                currentDom.style.height = `${newHeight}px`;
                                positionHandle(currentDom);
                            }
                        };

                        const onUp = (upEvent) => {
                            document.removeEventListener('mousemove', onMove);
                            document.removeEventListener('mouseup', onUp);
                            dragging = false;

                            const finalHeight = Math.max(24, Math.round(startHeight + (upEvent.clientY - startY)));
                            const rowNode = view.state.doc.nodeAt(rowPos);
                            if (rowNode) {
                                const tr = view.state.tr.setNodeMarkup(rowPos, undefined, { ...rowNode.attrs, height: finalHeight });
                                view.dispatch(tr);
                            }
                        };

                        document.addEventListener('mousemove', onMove);
                        document.addEventListener('mouseup', onUp);
                    });

                    return {
                        destroy() {
                            view.dom.removeEventListener('mousemove', onMouseMove);
                            handle.remove();
                        },
                    };
                },
            }),
        ];
    },
});
