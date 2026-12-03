// Fábrica Alpine do editor Tiptap (x-ui.editor.tiptap): estado, toolbar, modais e comandos. Precisa passar pelo Vite (e não por @script do Livewire) porque imports de pacote nu só resolvem no bundler.
import { Editor } from '@tiptap/core';
import { selectionCell, colCount } from '@tiptap/pm/tables';
import { highlightHtml, formatHtmlCode } from './html-code.js';
import { COLOR_PRESETS, hsvToRgb, rgbToHsv, rgbToHex, hexToRgb } from './color.js';
import { applyTextCase, detectCase } from './text-case.js';
import { buildExtensions } from './extensions/index.js';

// Guarda as instâncias reais do Tiptap FORA do objeto x-data (indexadas pelo
// elemento DOM do editor). Alpine torna reativa (via Proxy, mesma técnica do
// Vue) qualquer coisa guardada direto em "this" — e o Editor/View/State do
// ProseMirror é uma árvore de objetos mutáveis internamente, não feita pra
// ser observada por um Proxy reativo. Deixar "this.editor" apontar pro
// Editor de verdade fazia o Alpine ler um snapshot desatualizado do estado
// a cada clique, causando "Applying a mismatched transaction" em TODO
// comando da barra, mesmo com um único editor de verdade montado.
const tiptapInstances = new WeakMap();

// Fábrica do editor Tiptap (x-ui.editor.tiptap). Precisa viver aqui, não num
// bloco @script do Livewire, porque "import" de pacote nu (ex.: '@tiptap/core')
// só resolve quando o arquivo passa pelo Vite — dentro de @script o navegador
// executa o código sem bundler e o import falha silenciosamente.
export const tiptapEditor = (config) => {
    return {
        content: config.content || '',
        debounceTimer: null,

        init() {
            // Guarda contra inicialização duplicada: Alpine roda x-init duas
            // vezes neste componente na carga inicial da página (observado via
            // instrumentação), e sem isso o segundo new Editor() montaria um
            // segundo editor por cima do mesmo elemento, deixando dois
            // parágrafos vazios (e dois placeholders) na tela.
            if (tiptapInstances.has(this.$refs.editor)) {
                return;
            }

            const editor = new Editor({
                element: this.$refs.editor,
                extensions: buildExtensions(config),
                content: this.content,
                onUpdate: ({ editor }) => {
                    this.content = editor.getHTML();
                    // Debounced: sem isso, cada tecla dispararia uma requisição
                    // Livewire (via $wire.set no x-on:content-change).
                    clearTimeout(this.debounceTimer);
                    this.debounceTimer = setTimeout(() => {
                        this.$dispatch('content-change', this.content);
                    }, 400);
                },
                // Dispara em TODA transação (digitar, mover o cursor, trocar
                // seleção...) — só incrementa "tick" (propriedade reativa do
                // Alpine) pra forçar isActive()/can()/fontSizeValue() a
                // reavaliar. Sem isso, os botões (negrito/itálico ativo, o
                // número no stepper de fonte) nunca atualizavam depois do
                // primeiro render, porque eles leem direto da instância real
                // do Tiptap (fora do Proxy do Alpine) e o Alpine só reavalia
                // uma expressão quando algo QUE ELA LÊ é reativo.
                onTransaction: () => {
                    this.tick++;
                },
            });

            tiptapInstances.set(this.$refs.editor, editor);
        },

        tick: 0,

        // Menu "Formato" (Parágrafo ▾): um dropdown com 5 categorias
        // (Títulos/Em linha/Blocos/Alinhar/Estilos), cada uma abrindo um
        // submenu lateral ao passar o mouse — ver tiptap.blade.php.
        formatMenuOpen: false,
        formatSubmenu: null,

        toggleFormatMenu() {
            this.formatMenuOpen = !this.formatMenuOpen;
            if (!this.formatMenuOpen) {
                this.formatSubmenu = null;
            }
        },

        closeFormatMenu() {
            this.formatMenuOpen = false;
            this.formatSubmenu = null;
        },

        openSubmenu(name) {
            this.formatSubmenu = name;
        },

        // Rótulo do botão do menu "Formato" — mostra o bloco atual
        // (Título 1..6, Citação, Bloco de código, Div ou Parágrafo).
        currentBlockLabel() {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) {
                return 'Parágrafo';
            }
            for (let level = 1; level <= 6; level++) {
                if (editor.isActive('heading', { level })) {
                    return `Título ${level}`;
                }
            }
            if (editor.isActive('blockquote')) {
                return 'Citação';
            }
            if (editor.isActive('codeBlock')) {
                return 'Bloco de código';
            }
            if (editor.isActive('div')) {
                return 'Div';
            }
            return 'Parágrafo';
        },

        // Dropdown de "Cor do texto" / "Cor de destaque" (paleta de presets +
        // remover cor + abrir o Seletor de cor) e o modal "Seletor de cor"
        // (quadrado de saturação/valor + barra de matiz + R/G/B/hex) — igual
        // ao seletor de cor do Google Docs, que foi a referência pedida.
        colorPresets: COLOR_PRESETS,
        colorMenuOpen: null, // 'text' | 'highlight' | null
        colorModalOpen: false,
        colorModalTarget: 'text', // 'text' | 'highlight'
        colorModalDragging: null, // 'square' | 'hue' | null
        colorModalHue: 0,
        colorModalSat: 0,
        colorModalVal: 0,
        colorModalR: 0,
        colorModalG: 0,
        colorModalB: 0,
        colorModalHex: '#000000',

        toggleColorMenu(which) {
            this.colorMenuOpen = this.colorMenuOpen === which ? null : which;
        },

        closeColorMenu() {
            this.colorMenuOpen = null;
        },

        applyPresetColor(which, hex) {
            if (which === 'text') {
                this.cmd((editor) => editor.chain().setColor(hex).run());
            } else {
                this.cmd((editor) => editor.chain().setHighlight({ color: hex }).run());
            }
            this.closeColorMenu();
        },

        removeColor(which) {
            if (which === 'text') {
                this.cmd((editor) => editor.chain().unsetColor().run());
            } else {
                this.cmd((editor) => editor.chain().unsetHighlight().run());
            }
            this.closeColorMenu();
        },

        openColorModal(which) {
            this.colorModalTarget = which;
            const editor = tiptapInstances.get(this.$refs.editor);
            const attrs = editor ? editor.getAttributes(which === 'text' ? 'textStyle' : 'highlight') : {};
            this.colorModalHex = attrs.color || (which === 'text' ? '#000000' : '#fef08a');
            this.syncColorModalFromHex();
            this.colorModalOpen = true;
            this.colorMenuOpen = null;
        },

        closeColorModal() {
            this.colorModalOpen = false;
            this.colorModalDragging = null;
        },

        saveColorModal() {
            if (this.colorModalTarget === 'text') {
                this.cmd((editor) => editor.chain().setColor(this.colorModalHex).run());
            } else {
                this.cmd((editor) => editor.chain().setHighlight({ color: this.colorModalHex }).run());
            }
            this.closeColorModal();
        },

        syncColorModalFromHsv() {
            const { r, g, b } = hsvToRgb(this.colorModalHue, this.colorModalSat, this.colorModalVal);
            this.colorModalR = r;
            this.colorModalG = g;
            this.colorModalB = b;
            this.colorModalHex = rgbToHex(r, g, b);
        },

        syncColorModalFromRgb() {
            const { h, s, v } = rgbToHsv(this.colorModalR, this.colorModalG, this.colorModalB);
            this.colorModalHue = h;
            this.colorModalSat = s;
            this.colorModalVal = v;
            this.colorModalHex = rgbToHex(this.colorModalR, this.colorModalG, this.colorModalB);
        },

        syncColorModalFromHex() {
            const rgb = hexToRgb(this.colorModalHex);
            if (!rgb) {
                return;
            }
            this.colorModalR = rgb.r;
            this.colorModalG = rgb.g;
            this.colorModalB = rgb.b;
            const { h, s, v } = rgbToHsv(rgb.r, rgb.g, rgb.b);
            this.colorModalHue = h;
            this.colorModalSat = s;
            this.colorModalVal = v;
        },

        updateSquareFromEvent(event) {
            const rect = this.$refs.colorSquare.getBoundingClientRect();
            const x = Math.min(Math.max(event.clientX - rect.left, 0), rect.width);
            const y = Math.min(Math.max(event.clientY - rect.top, 0), rect.height);
            this.colorModalSat = (x / rect.width) * 100;
            this.colorModalVal = 100 - (y / rect.height) * 100;
            this.syncColorModalFromHsv();
        },

        updateHueFromEvent(event) {
            const rect = this.$refs.colorHueSlider.getBoundingClientRect();
            const y = Math.min(Math.max(event.clientY - rect.top, 0), rect.height);
            this.colorModalHue = (y / rect.height) * 360;
            this.syncColorModalFromHsv();
        },

        // Menu "Aa" (minúsculas / MAIÚSCULAS / Primeira Letra Maiúscula) —
        // transforma o texto selecionado na própria seleção, preservando
        // negrito/itálico/etc. (troca só o conteúdo de cada nó de texto, não
        // o nó em si).
        caseMenuOpen: false,

        toggleCaseMenu() {
            this.caseMenuOpen = !this.caseMenuOpen;
        },

        closeCaseMenu() {
            this.caseMenuOpen = false;
        },

        transformCase(mode) {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) {
                return;
            }
            const { from, to } = editor.state.selection;
            if (from === to) {
                this.closeCaseMenu();
                return;
            }
            const tr = editor.state.tr;
            editor.state.doc.nodesBetween(from, to, (node, pos) => {
                if (!node.isText) {
                    return;
                }
                const start = Math.max(from, pos);
                const end = Math.min(to, pos + node.text.length);
                if (start >= end) {
                    return;
                }
                const slice = node.text.slice(start - pos, end - pos);
                tr.insertText(applyTextCase(slice, mode), start, end);
            });
            editor.view.dispatch(tr);
            this.closeCaseMenu();
        },

        // Lê a caixa do texto selecionado pra marcar a opção ativa no menu
        // "Aa" — não é um estado salvo, é uma dedução a partir do texto.
        detectTextCase() {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) {
                return null;
            }
            const { from, to } = editor.state.selection;
            if (from === to) {
                return null;
            }
            return detectCase(editor.state.doc.textBetween(from, to, ' '));
        },

        // Executa um comando no editor de verdade (fora do Proxy reativo).
        // Uso na toolbar: @click="cmd(e => e.chain().toggleBold().run())"
        cmd(run) {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (editor) {
                editor.chain().focus().run();
                run(editor);
            }
        },

        isActive(name, attrs) {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            return editor ? editor.isActive(name, attrs) : false;
        },

        can(action) {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            return editor ? editor.can()[action]() : false;
        },

        // Modal "Inserir/editar link" (abas Geral/Enviar arquivo) — a aba de upload
        // reaproveita o wire:model do botão de imagem da toolbar (ver
        // "linkModalUploadPending" no listener "tiptap-image-inserted" do
        // componente, no tiptap.blade.php, e o comentário no topo do arquivo).
        linkModalOpen: false,
        linkModalTab: 'general', // 'general' | 'upload'
        linkModalUrl: '',
        linkModalText: '',
        linkModalTitle: '',
        linkModalTarget: '_self', // '_self' | '_blank'
        linkModalUploadPending: false,

        openLinkModal() {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) {
                return;
            }
            const { from, to, empty } = editor.state.selection;
            const attrs = editor.getAttributes('link');
            this.linkModalUrl = attrs.href || '';
            this.linkModalTitle = attrs.title || '';
            this.linkModalTarget = attrs.target === '_blank' ? '_blank' : '_self';
            this.linkModalText = empty ? '' : editor.state.doc.textBetween(from, to, ' ');
            this.linkModalTab = 'general';
            this.linkModalOpen = true;
        },

        closeLinkModal() {
            this.linkModalOpen = false;
            this.linkModalUploadPending = false;
        },

        saveLinkModal() {
            const url = this.linkModalUrl.trim();
            if (!url) {
                this.closeLinkModal();
                return;
            }
            const linkAttrs = {
                href: url,
                target: this.linkModalTarget === '_blank' ? '_blank' : null,
                title: this.linkModalTitle.trim() || null,
            };
            const displayText = this.linkModalText.trim();
            this.cmd((editor) => {
                const { from, to, empty } = editor.state.selection;
                if (empty) {
                    editor.chain().insertContent({
                        type: 'text',
                        text: displayText || url,
                        marks: [{ type: 'link', attrs: linkAttrs }],
                    }).run();
                    return;
                }
                const currentText = editor.state.doc.textBetween(from, to, ' ');
                if (displayText && displayText !== currentText) {
                    editor.chain().insertContentAt({ from, to }, {
                        type: 'text',
                        text: displayText,
                        marks: [{ type: 'link', attrs: linkAttrs }],
                    }).run();
                    return;
                }
                editor.chain().extendMarkRange('link').setLink(linkAttrs).run();
            });
            this.closeLinkModal();
        },

        // Insere no texto a imagem cujo upload o Livewire acabou de
        // terminar (ver updatedBodyImage() no componente admin). Vem como
        // URL de storage, não base64 — base64 inflava o payload do
        // Livewire (que reenvia o corpo inteiro a cada edição) acima do
        // limite de 1MB em imagens de tamanho normal.
        insertImageUrl(url) {
            // Entra em 50% por padrão (não "muito grande" no artigo); o
            // redimensionamento pelos handles deixa trocar depois.
            this.cmd((editor) => {
                editor.chain().setImage({ src: url, width: '50%' }).run();

                // Depois do setImage a seleção fica no próprio nó da
                // imagem (NodeSelection) — encadear um insertContent direto
                // SUBSTITUIRIA essa seleção (ou seja, a imagem recém-criada
                // seria apagada). Por isso isso aqui é um comando separado,
                // com posição explícita, e só roda se não houver NADA
                // depois da imagem (ela ficou no fim do documento) — sem
                // isso não existe nenhuma posição de texto válida pra
                // clicar/continuar depois dela.
                const after = editor.state.selection.to;
                const hasNodeAfter = editor.state.doc.resolve(after).nodeAfter;
                if (!hasNodeAfter) {
                    editor.chain().insertContentAt(after, { type: 'paragraph' }).run();
                }
            });
        },

        // Botão "Inserir imagem" da toolbar: insere a caixa "Solte o arquivo
        // aqui" (ImagePlaceholder) em vez de abrir o seletor de arquivo
        // direto — igual ao Tiptap/TinyMCE, dá pra escolher arquivo OU
        // colar uma URL na própria barrinha flutuante da caixa.
        insertImagePlaceholder() {
            this.cmd((editor) => {
                editor.chain().insertContent({ type: 'imagePlaceholder' }).run();
            });
        },

        // Posição (no documento) do ImagePlaceholder esperando o resultado
        // de um upload disparado por ele mesmo (botão "Enviar arquivo" ou
        // arquivo arrastado direto na caixa) — ver handleImageInserted().
        pendingPlaceholderPos: null,

        // Troca o ImagePlaceholder na posição "pos" por uma imagem de
        // verdade — mesmo cuidado do insertImageUrl() com não deixar a
        // imagem sem nenhuma posição de texto válida depois dela.
        resolvePlaceholderToImage(pos, url) {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) {
                return;
            }
            const node = editor.state.doc.nodeAt(pos);
            if (!node || node.type.name !== 'imagePlaceholder') {
                return;
            }
            editor.chain().focus().command(({ tr }) => {
                tr.replaceWith(pos, pos + node.nodeSize, editor.schema.nodes.image.create({ src: url, width: '50%' }));
                return true;
            }).run();
            const after = pos + 1;
            if (!editor.state.doc.resolve(after).nodeAfter) {
                editor.chain().insertContentAt(after, { type: 'paragraph' }).run();
            }
        },

        // Único handler do evento "tiptap-image-inserted" (disparado pelo
        // Livewire quando o upload termina — ver updated{uploadModel}() no
        // componente host) — decide o que fazer com a URL de acordo com
        // quem pediu o upload: a aba "Upload" do modal de link, um
        // ImagePlaceholder pendente, ou (fallback) inserir direto no cursor.
        handleImageInserted(url) {
            if (this.linkModalUploadPending) {
                this.linkModalUrl = url;
                this.linkModalUploadPending = false;
                this.linkModalTab = 'general';
                return;
            }
            if (this.pendingPlaceholderPos !== null) {
                this.resolvePlaceholderToImage(this.pendingPlaceholderPos, url);
                this.pendingPlaceholderPos = null;
                return;
            }
            this.insertImageUrl(url);
        },

        // Arquivo solto direto na caixa "Solte o arquivo aqui" (evento
        // "image-placeholder-file", disparado pelo NodeView do
        // ImagePlaceholder): injeta o arquivo (via DataTransfer, já que não
        // dá pra copiar um FileList de um input pra outro diretamente) no
        // input real ligado ao wire:model e dispara "change" nele — o
        // Livewire sobe o arquivo exatamente como se tivesse sido escolhido
        // ali, sem precisar de nenhuma propriedade/método novo no host.
        receiveDroppedFile(pos, file) {
            this.pendingPlaceholderPos = pos;
            const transfer = new DataTransfer();
            transfer.items.add(file);
            this.$refs.imageInput.files = transfer.files;
            this.$refs.imageInput.dispatchEvent(new Event('change', { bubbles: true }));
        },

        // Alinhar/legenda/ALT da imagem agora moram na barrinha flutuante
        // que aparece ao selecionar a imagem (ver addNodeView() em extensions/resizable-image.js) —
        // ela chama o editor direto, não passa por aqui.

        // Menu "Tabela" da toolbar — grade pra escolher tamanho, e os
        // submenus Célula/Linha/Coluna/Ordenar + Propriedades da tabela/
        // Excluir tabela.
        tableMenuOpen: false,
        tableSubmenu: null, // 'table' | 'cell' | 'row' | 'column' | 'sort' | null
        gridHoverRows: 0,
        gridHoverCols: 0,

        toggleTableMenu() {
            this.tableMenuOpen = !this.tableMenuOpen;
            if (!this.tableMenuOpen) {
                this.tableSubmenu = null;
            }
        },

        closeTableMenu() {
            this.tableMenuOpen = false;
            this.tableSubmenu = null;
            this.gridHoverRows = 0;
            this.gridHoverCols = 0;
        },

        // Menu "Alinhamento" (Esquerda/Centro/Direita/Justificado) — igual TinyMCE.
        alignMenuOpen: false,

        toggleAlignMenu() {
            this.alignMenuOpen = !this.alignMenuOpen;
        },

        closeAlignMenu() {
            this.alignMenuOpen = false;
        },

        openTableSubmenu(name) {
            this.tableSubmenu = name;
        },

        insertTableGrid(rows, cols) {
            this.cmd((editor) => editor.chain().insertTable({ rows, cols, withHeaderRow: true }).run());
            this.closeTableMenu();
        },

        // Habilita/desabilita Célula/Linha/Coluna/Ordenar/Propriedades da
        // tabela/Excluir tabela no menu — "Tabela" (inserir nova) fica
        // sempre habilitado.
        insideTable() {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            return editor ? editor.isActive('table') : false;
        },

        // Ordena as linhas da tabela pela coluna onde o cursor está — a
        // primeira linha só é tratada como cabeçalho (e fica fixa no topo)
        // se todas as células dela forem <th>. Sem comando equivalente em
        // @tiptap/extension-table, por isso usa prosemirror-tables direto
        // (selectionCell/colCount) pra achar a coluna e refaz a tabela com
        // as linhas na nova ordem.
        sortTableColumn(direction) {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor || !editor.isActive('table')) {
                return;
            }
            this.cmd((ed) => {
                let $cell;
                try {
                    $cell = selectionCell(ed.state);
                } catch {
                    return;
                }
                const col = colCount($cell);
                const table = $cell.node(-1);
                const tablePos = $cell.before(-1);

                const rows = [];
                table.forEach((rowNode) => rows.push(rowNode));

                const isHeaderRow = (rowNode) => {
                    let allHeader = rowNode.childCount > 0;
                    rowNode.forEach((cell) => {
                        if (cell.type.name !== 'tableHeader') {
                            allHeader = false;
                        }
                    });
                    return allHeader;
                };

                const headerRows = rows.filter(isHeaderRow);
                const bodyRows = rows.filter((row) => !isHeaderRow(row));

                const textOf = (rowNode) => {
                    const cell = rowNode.maybeChild(col);
                    return cell ? cell.textContent.trim() : '';
                };

                bodyRows.sort((a, b) => {
                    const textA = textOf(a);
                    const textB = textOf(b);
                    const numA = parseFloat(textA.replace(',', '.'));
                    const numB = parseFloat(textB.replace(',', '.'));
                    const cmp = (!Number.isNaN(numA) && !Number.isNaN(numB))
                        ? numA - numB
                        : textA.localeCompare(textB, 'pt-BR', { numeric: true, sensitivity: 'base' });
                    return direction === 'desc' ? -cmp : cmp;
                });

                const newTable = table.type.create(table.attrs, [...headerRows, ...bodyRows]);
                ed.view.dispatch(ed.state.tr.replaceWith(tablePos, tablePos + table.nodeSize, newTable));
            });
            this.closeTableMenu();
        },

        // Modal "Propriedades da tabela" (largura + alinhamento) — ver TableWithStyle
        // em app.js para os atributos "width"/"align" da própria tabela.
        tablePropertiesOpen: false,
        tablePropertiesWidth: '',
        tablePropertiesAlign: '',

        openTablePropertiesModal() {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor || !editor.isActive('table')) {
                return;
            }
            const attrs = editor.getAttributes('table');
            this.tablePropertiesWidth = attrs.width || '';
            this.tablePropertiesAlign = attrs.align || '';
            this.tablePropertiesOpen = true;
            this.closeTableMenu();
        },

        closeTablePropertiesModal() {
            this.tablePropertiesOpen = false;
        },

        saveTableProperties() {
            this.cmd((editor) => editor.chain().updateAttributes('table', {
                width: this.tablePropertiesWidth.trim() || null,
                align: this.tablePropertiesAlign || null,
            }).run());
            this.closeTablePropertiesModal();
        },

        toggleTaskList() {
            this.cmd((editor) => editor.chain().toggleTaskList().run());
        },

        // Menus "Estilos de lista" dos botões de lista (igual TinyMCE): o ícone
        // continua ligando/desligando a lista com um clique, a setinha ao
        // lado abre a grade de estilos (list-style-type via BulletListWithStyle/
        // OrderedListWithStyle, ver app.js).
        bulletListMenuOpen: false,
        orderedListMenuOpen: false,

        toggleBulletListMenu() {
            this.bulletListMenuOpen = !this.bulletListMenuOpen;
        },

        closeBulletListMenu() {
            this.bulletListMenuOpen = false;
        },

        toggleOrderedListMenu() {
            this.orderedListMenuOpen = !this.orderedListMenuOpen;
        },

        closeOrderedListMenu() {
            this.orderedListMenuOpen = false;
        },

        setBulletListStyle(listStyleType) {
            this.cmd((editor) => {
                if (!editor.isActive('bulletList')) {
                    editor.chain().toggleBulletList().run();
                }
                editor.chain().updateAttributes('bulletList', { listStyleType }).run();
            });
            this.closeBulletListMenu();
        },

        setOrderedListStyle(listStyleType) {
            this.cmd((editor) => {
                if (!editor.isActive('orderedList')) {
                    editor.chain().toggleOrderedList().run();
                }
                editor.chain().updateAttributes('orderedList', { listStyleType }).run();
            });
            this.closeOrderedListMenu();
        },

        // Remove toda formatação (marcas de texto + títulos/listas/citação
        // etc., voltando tudo a parágrafo simples) da seleção atual.
        clearFormatting() {
            this.cmd((editor) => editor.chain().unsetAllMarks().clearNodes().run());
        },

        fontSizeValue() {
            this.tick; // eslint-disable-line no-unused-expressions
            const editor = tiptapInstances.get(this.$refs.editor);
            const size = editor?.getAttributes('textStyle')?.fontSize;
            return size ? parseInt(size, 10) : 16;
        },

        setFontSize(px) {
            const size = Math.min(72, Math.max(8, px));
            this.cmd((editor) => editor.chain().setFontSize(`${size}px`).run());
        },

        // Modal "Ver código" (igual TinyMCE): abre com o HTML atual, deixa
        // editar com realce de sintaxe + números de linha, e só aplica de
        // volta no editor WYSIWYG se clicar "Salvar código" — "Cancelar"
        // descarta o que foi digitado ali.
        codeViewOpen: false,
        codeViewContent: '',
        codeViewFullscreen: false,
        codeFontSize: 13,

        openCodeView() {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (!editor) return;
            this.codeViewContent = formatHtmlCode(editor.getHTML());
            this.codeViewOpen = true;
        },

        cancelCodeView() {
            this.codeViewOpen = false;
        },

        saveCodeView() {
            const editor = tiptapInstances.get(this.$refs.editor);
            if (editor) {
                editor.commands.setContent(this.codeViewContent);
                this.content = editor.getHTML();
                this.$dispatch('content-change', this.content);
            }
            this.codeViewOpen = false;
        },

        highlightedCodeView() {
            return highlightHtml(this.codeViewContent);
        },

        codeViewLines() {
            return this.codeViewContent.split('\n').length;
        },

        formatCode() {
            this.codeViewContent = formatHtmlCode(this.codeViewContent);
        },

        async copyCode() {
            try {
                // navigator.clipboard só existe em contexto seguro (https/
                // localhost) — em dev local (http://intranet.test) ela nem
                // existe no objeto navigator, por isso o fallback abaixo com
                // um textarea temporário + execCommand("copy"), que funciona
                // em http também (API mais antiga, mas ainda suportada).
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(this.codeViewContent);
                } else {
                    const temp = document.createElement('textarea');
                    temp.value = this.codeViewContent;
                    temp.style.position = 'fixed';
                    temp.style.opacity = '0';
                    document.body.appendChild(temp);
                    temp.select();
                    document.execCommand('copy');
                    document.body.removeChild(temp);
                }
                this.codeCopied = true;
                setTimeout(() => { this.codeCopied = false; }, 1500);
            } catch {
                // Mesmo com o fallback, copiar pode falhar (ex.: aba sem
                // foco) — nesse caso só não mostra a confirmação.
            }
        },
        codeCopied: false,

        fullscreen: false,
        toggleFullscreen() {
            this.fullscreen = !this.fullscreen;
        },
    };
};
