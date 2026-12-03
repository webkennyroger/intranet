// Monta a lista de extensões do editor Tiptap (StarterKit + extensões próprias), na mesma ordem em que sempre foram registradas.
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import TextAlign from '@tiptap/extension-text-align';
import Underline from '@tiptap/extension-underline';
import Highlight from '@tiptap/extension-highlight';
import { TextStyle } from '@tiptap/extension-text-style';
import Color from '@tiptap/extension-color';
import TableCell from '@tiptap/extension-table-cell';
import TableHeader from '@tiptap/extension-table-header';
import TaskList from '@tiptap/extension-task-list';
import TaskItem from '@tiptap/extension-task-item';
import Superscript from '@tiptap/extension-superscript';
import Subscript from '@tiptap/extension-subscript';
import { FontFamily, FontSize, SmallCaps, Subtitle } from './text-marks.js';
import { LinkWithTitle, LinkShortcut } from './link.js';
import { Div, BulletListWithStyle, OrderedListWithStyle } from './blocks.js';
import { ResizableImage } from './resizable-image.js';
import { TableWithStyle, TableRowWithHeight, TableRowResizing } from './table.js';
import { TableFloatingToolbar } from './table-floating-toolbar.js';
import { ImagePlaceholder } from './image-placeholder.js';

export function buildExtensions(config) {
    return [
        StarterKit.configure({
            bulletList: false,
            orderedList: false,
            // O StarterKit do Tiptap 3 já inclui Link e Underline;
            // aqui eles entram abaixo (LinkWithTitle e Underline),
            // então desligar evita extensão duplicada.
            link: false,
            underline: false,
        }),
        BulletListWithStyle,
        OrderedListWithStyle,
        ResizableImage.configure({
            allowBase64: true,
        }),
        ImagePlaceholder,
        LinkWithTitle.configure({
            openOnClick: false,
        }),
        LinkShortcut,
        Placeholder.configure({
            placeholder: config.placeholder,
        }),
        TextAlign.configure({
            types: ['heading', 'paragraph'],
        }),
        Underline,
        TextStyle,
        Color,
        FontFamily,
        FontSize,
        Highlight.configure({
            multicolor: true,
        }),
        TableWithStyle.configure({
            resizable: true,
            // Padrão do prosemirror-tables é 5px — fácil de errar
            // e acabar arrastando a borda errada depois que uma
            // coluna já mudou de largura (a borda nova "andou").
            handleWidth: 10,
            // Padrão é false: o próprio pacote desfaz sozinho
            // qualquer NodeSelection na tabela inteira (ela só
            // deixa selecionar célula/linha/coluna por dentro).
            // Sem isto, a alça de "mover tabela" não consegue
            // deixar a tabela selecionada — a seleção volta pra
            // onde estava um instante depois.
            allowTableNodeSelection: true,
        }),
        TableRowWithHeight,
        TableCell,
        TableHeader,
        TableFloatingToolbar,
        TableRowResizing,
        TaskList,
        TaskItem.configure({
            nested: true,
            // O rótulo padrão do checkbox vem em inglês ("Task item
            // checkbox for ...") e é o que o leitor de tela anuncia
            // no editor; só o NodeView usa isso, o HTML salvo não.
            a11y: {
                checkboxLabel: (node) => `Item de tarefa: ${node.textContent || 'item de tarefa vazio'}`,
            },
        }),
        Superscript,
        Subscript,
        Div,
        SmallCaps,
        Subtitle,
    ];
}
